<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Expenses\Enums\SubscriptionBillingCycle;
use App\Domains\Expenses\Enums\SubscriptionStatus;
use App\Domains\Expenses\Models\ExpenseDetail;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function __construct(
        private readonly TransactionPostingService $transactionPostingService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getSummary(User $user): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');
        $baseScale = (int) (Currency::query()->where('code', $baseCurrency)->value('decimal_digits') ?? 2);
        $today = Carbon::today();
        $in30Days = $today->copy()->addDays(30);

        $activeSubs = Subscription::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->get();

        $totalAnnualBase = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $dueNext30Count = 0;
        $priceHikeCount = 0;

        foreach ($activeSubs as $sub) {
            $baseAmount = $this->toBaseAmount($user, $sub->amount, $sub->currency_code, $baseCurrency, $baseScale, $today->toDateString());
            $annual = $baseAmount->multipliedBy((string) $sub->billing_cycle->annualMultiplier())
                ->toScale(4, RoundingMode::HalfUp);
            $totalAnnualBase = $totalAnnualBase->plus($annual)->toScale(4, RoundingMode::HalfUp);

            if ($sub->next_billing_date->gte($today) && $sub->next_billing_date->lte($in30Days)) {
                $dueNext30Count++;
            }
            if ($sub->previous_amount !== null && BigDecimal::of($sub->amount)->isGreaterThan(BigDecimal::of($sub->previous_amount))) {
                $priceHikeCount++;
            }
        }

        $totalMonthlyBase = $totalAnnualBase->dividedBy('12', 4, RoundingMode::HalfUp);

        return [
            'base_currency_code' => $baseCurrency,
            'active_count' => $activeSubs->count(),
            'monthly_equivalent_base' => $totalMonthlyBase->__toString(),
            'annual_equivalent_base' => $totalAnnualBase->__toString(),
            'due_next_30_days_count' => $dueNext30Count,
            'price_hike_count' => $priceHikeCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{subscription: Subscription, transaction: Transaction, price_change_detected: bool, price_delta_percent: string|null}
     */
    public function recordPayment(User $user, Subscription $sub, array $data): array
    {
        if ($sub->status === SubscriptionStatus::CANCELLED) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot record a payment for a cancelled subscription.',
                422,
            );
        }

        $accountId = isset($data['financial_account_id'])
            ? (int) $data['financial_account_id']
            : $sub->financial_account_id;

        if ($accountId === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'A financial account is required to record a subscription payment.',
                422,
                ['financial_account_id' => ['Select a financial account to pay from.']],
            );
        }

        $paidAmountDec = BigDecimal::of((string) ($data['amount'] ?? $sub->amount))->toScale(4, RoundingMode::HalfUp);
        if (! $paidAmountDec->isPositive()) {
            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Payment amount must be greater than zero.', 422);
        }

        $paidDate = (string) ($data['payment_date'] ?? Carbon::today()->toDateString());

        /** @var array{subscription: Subscription, transaction: Transaction, price_change_detected: bool, price_delta_percent: string|null} $result */
        $result = DB::transaction(function () use ($user, $sub, $accountId, $paidAmountDec, $paidDate, $data): array {
            /** @var Subscription $locked */
            $locked = Subscription::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($sub->id);

            $oldAmountDec = BigDecimal::of($locked->amount)->toScale(4, RoundingMode::HalfUp);
            $priceChanged = ! $paidAmountDec->isEqualTo($oldAmountDec);
            $deltaPct = null;

            if ($priceChanged && $oldAmountDec->isPositive()) {
                $deltaPct = $paidAmountDec->minus($oldAmountDec)
                    ->dividedBy($oldAmountDec, 6, RoundingMode::HalfUp)
                    ->multipliedBy('100')
                    ->toScale(2, RoundingMode::HalfUp)
                    ->__toString();
            }

            $merchant = $locked->merchant;
            $txn = $this->transactionPostingService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::EXPENSE,
                financialAccountId: $accountId,
                transactionDate: $paidDate,
                amount: $paidAmountDec->__toString(),
                description: "Subscription: {$locked->name}",
                categoryId: $locked->category_id,
                payee: $merchant !== null ? $merchant->name : $locked->name,
                notes: isset($data['notes']) ? (string) $data['notes'] : $locked->notes,
            ));

            $txn->forceFill([
                'source_module' => 'subscription',
                'source_record_id' => $locked->id,
            ])->save();

            ExpenseDetail::query()->create([
                'user_id' => $user->id,
                'transaction_id' => $txn->id,
                'merchant_id' => $locked->merchant_id,
                'expense_nature' => ExpenseNature::FIXED,
                'is_essential' => false,
                'is_business_activity' => false,
                'is_tax_relevant' => false,
                'is_reimbursable' => false,
                'personal_share_amount' => $paidAmountDec->__toString(),
                'reimbursable_share_amount' => '0.0000',
            ]);

            $nextDate = $this->advanceBillingDate($locked->next_billing_date, $locked->billing_cycle);
            $updatePayload = [
                'next_billing_date' => $nextDate->toDateString(),
            ];
            if ($priceChanged) {
                $updatePayload['previous_amount'] = $oldAmountDec->__toString();
                $updatePayload['amount'] = $paidAmountDec->__toString();
            }

            $locked->update($updatePayload);

            return [
                'subscription' => $locked->refresh()->load(['category', 'financialAccount', 'merchant']),
                'transaction' => $txn->refresh(),
                'price_change_detected' => $priceChanged,
                'price_delta_percent' => $deltaPct,
            ];
        });

        return $result;
    }

    public function monthlyEquivalentNative(Subscription $sub): string
    {
        return BigDecimal::of($sub->amount)
            ->multipliedBy((string) $sub->billing_cycle->annualMultiplier())
            ->dividedBy('12', 4, RoundingMode::HalfUp)
            ->__toString();
    }

    public function annualEquivalentNative(Subscription $sub): string
    {
        return BigDecimal::of($sub->amount)
            ->multipliedBy((string) $sub->billing_cycle->annualMultiplier())
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    private function advanceBillingDate(Carbon $current, SubscriptionBillingCycle $cycle): Carbon
    {
        return match ($cycle) {
            SubscriptionBillingCycle::WEEKLY => $current->copy()->addWeek(),
            SubscriptionBillingCycle::BIWEEKLY => $current->copy()->addWeeks(2),
            SubscriptionBillingCycle::MONTHLY => $current->copy()->addMonthNoOverflow(),
            SubscriptionBillingCycle::QUARTERLY => $current->copy()->addMonthsNoOverflow(3),
            SubscriptionBillingCycle::SEMI_ANNUAL => $current->copy()->addMonthsNoOverflow(6),
            SubscriptionBillingCycle::ANNUAL => $current->copy()->addYearNoOverflow(),
        };
    }

    private function toBaseAmount(
        User $user,
        string $amount,
        string $currencyCode,
        string $baseCurrency,
        int $baseScale,
        string $date,
    ): BigDecimal {
        if ($currencyCode === $baseCurrency) {
            return BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        }

        $nativeScale = (int) (Currency::query()->where('code', $currencyCode)->value('decimal_digits') ?? 2);
        $resolved = $this->fxResolver->resolve($user->id, $currencyCode, $baseCurrency, $date);
        $converted = $this->moneyMath->convert(
            new MoneyValue($amount, $currencyCode, $nativeScale),
            $baseCurrency,
            $baseScale,
            $resolved->rate,
        );

        return BigDecimal::of($converted->amount)->toScale(4, RoundingMode::HalfUp);
    }
}
