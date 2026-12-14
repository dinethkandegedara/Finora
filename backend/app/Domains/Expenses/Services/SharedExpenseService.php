<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Expenses\Enums\SharedSplitStatus;
use App\Domains\Expenses\Models\ExpenseDetail;
use App\Domains\Expenses\Models\SharedExpenseSplit;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Reference\Models\Currency;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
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

class SharedExpenseService
{
    public function __construct(
        private readonly TransactionPostingService $transactionPostingService,
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly SystemLedgerProvisioner $ledgerProvisioner,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{transaction: Transaction, expense_detail: ExpenseDetail, splits: list<SharedExpenseSplit>}
     */
    public function create(User $user, array $data): array
    {
        /** @var FinancialAccount $account */
        $account = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail((int) $data['financial_account_id']);

        if ($account->is_archived) {
            throw new FinoraDomainException(ErrorCode::ACCOUNT_ARCHIVED, 'Cannot post shared expense on an archived account.', 422);
        }

        /** @var Category $category */
        $category = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::EXPENSE->value)
            ->findOrFail((int) $data['category_id']);

        $totalDec = BigDecimal::of((string) $data['total_amount'])->toScale(4, RoundingMode::HalfUp);
        if (! $totalDec->isPositive()) {
            throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Total amount must be greater than zero.', 422);
        }

        $currencyCode = $account->currency_code;
        $nativeScale = (int) (Currency::query()->where('code', $currencyCode)->value('decimal_digits') ?? 2);
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : $currencyCode);
        $baseScale = (int) (Currency::query()->where('code', $baseCurrency)->value('decimal_digits') ?? 2);

        $splitMode = (string) ($data['split_mode'] ?? 'exact_amounts');
        /** @var list<array<string, mixed>> $participants */
        $participants = isset($data['participants']) && is_array($data['participants']) ? array_values($data['participants']) : [];

        if ($participants === []) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'At least one participant is required for a shared expense.', 422);
        }

        // Compute personalShare & per-participant shares according to split_mode
        $resolvedParticipants = [];
        $personalShareDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        if ($splitMode === 'equal_split') {
            $includeSelf = array_key_exists('include_self', $data) ? (bool) $data['include_self'] : true;
            $parts = count($participants) + ($includeSelf ? 1 : 0);
            $allocated = $this->moneyMath->allocateEqual(new MoneyValue($totalDec->__toString(), $currencyCode, $nativeScale), $parts);
            $cursor = 0;
            if ($includeSelf) {
                $personalShareDec = BigDecimal::of($allocated[$cursor++]->amount)->toScale(4, RoundingMode::HalfUp);
            }
            foreach ($participants as $p) {
                $resolvedParticipants[] = [
                    'participant_name' => (string) $p['participant_name'],
                    'participant_contact' => isset($p['participant_contact']) ? (string) $p['participant_contact'] : null,
                    'share_amount' => BigDecimal::of($allocated[$cursor++]->amount)->toScale(4, RoundingMode::HalfUp),
                    'due_date' => isset($p['due_date']) ? (string) $p['due_date'] : null,
                    'notes' => isset($p['notes']) ? (string) $p['notes'] : null,
                ];
            }
        } elseif ($splitMode === 'full_reimbursable') {
            $personalShareDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            if (count($participants) === 1 && ! isset($participants[0]['share_amount'])) {
                $resolvedParticipants[] = [
                    'participant_name' => (string) $participants[0]['participant_name'],
                    'participant_contact' => isset($participants[0]['participant_contact']) ? (string) $participants[0]['participant_contact'] : null,
                    'share_amount' => $totalDec,
                    'due_date' => isset($participants[0]['due_date']) ? (string) $participants[0]['due_date'] : null,
                    'notes' => isset($participants[0]['notes']) ? (string) $participants[0]['notes'] : null,
                ];
            } else {
                foreach ($participants as $p) {
                    $resolvedParticipants[] = [
                        'participant_name' => (string) $p['participant_name'],
                        'participant_contact' => isset($p['participant_contact']) ? (string) $p['participant_contact'] : null,
                        'share_amount' => BigDecimal::of((string) ($p['share_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp),
                        'due_date' => isset($p['due_date']) ? (string) $p['due_date'] : null,
                        'notes' => isset($p['notes']) ? (string) $p['notes'] : null,
                    ];
                }
            }
        } elseif ($splitMode === 'percentage_split') {
            $weights = [];
            $selfPct = isset($data['personal_percent']) ? BigDecimal::of((string) $data['personal_percent']) : BigDecimal::zero();
            $hasSelf = $selfPct->isPositive();
            if ($hasSelf) {
                $weights[] = $selfPct->__toString();
            }
            foreach ($participants as $p) {
                $weights[] = (string) ($p['share_percent'] ?? '0');
            }
            $allocated = array_values($this->moneyMath->allocateByWeights(new MoneyValue($totalDec->__toString(), $currencyCode, $nativeScale), $weights));
            $cursor = 0;
            if ($hasSelf) {
                $personalShareDec = BigDecimal::of($allocated[$cursor++]->amount)->toScale(4, RoundingMode::HalfUp);
            }
            foreach ($participants as $p) {
                $resolvedParticipants[] = [
                    'participant_name' => (string) $p['participant_name'],
                    'participant_contact' => isset($p['participant_contact']) ? (string) $p['participant_contact'] : null,
                    'share_amount' => BigDecimal::of($allocated[$cursor++]->amount)->toScale(4, RoundingMode::HalfUp),
                    'due_date' => isset($p['due_date']) ? (string) $p['due_date'] : null,
                    'notes' => isset($p['notes']) ? (string) $p['notes'] : null,
                ];
            }
        } else {
            // exact_amounts
            $personalShareDec = isset($data['personal_share_amount'])
                ? BigDecimal::of((string) $data['personal_share_amount'])->toScale(4, RoundingMode::HalfUp)
                : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            foreach ($participants as $p) {
                $resolvedParticipants[] = [
                    'participant_name' => (string) $p['participant_name'],
                    'participant_contact' => isset($p['participant_contact']) ? (string) $p['participant_contact'] : null,
                    'share_amount' => BigDecimal::of((string) ($p['share_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp),
                    'due_date' => isset($p['due_date']) ? (string) $p['due_date'] : null,
                    'notes' => isset($p['notes']) ? (string) $p['notes'] : null,
                ];
            }
        }

        $reimbursableDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($resolvedParticipants as $rp) {
            if (! $rp['share_amount']->isPositive()) {
                throw new FinoraDomainException(ErrorCode::INVALID_MONETARY_AMOUNT, 'Every participant share must be greater than zero.', 422);
            }
            $reimbursableDec = $reimbursableDec->plus($rp['share_amount'])->toScale(4, RoundingMode::HalfUp);
        }

        if (! $personalShareDec->plus($reimbursableDec)->isEqualTo($totalDec)) {
            throw new FinoraDomainException(
                ErrorCode::SPLIT_SUM_MISMATCH,
                'Personal share plus participant shares must equal the total amount paid.',
                422,
            );
        }

        $txnDate = (string) $data['transaction_date'];
        if ($currencyCode === $baseCurrency) {
            $fxRate = '1.0000000000';
            $baseTotalStr = $totalDec->__toString();
        } else {
            $resolvedFx = $this->fxResolver->resolve($user->id, $currencyCode, $baseCurrency, $txnDate);
            $fxRate = $resolvedFx->rate;
            $baseTotalStr = $this->moneyMath->convert(
                new MoneyValue($totalDec->__toString(), $currencyCode, $nativeScale),
                $baseCurrency,
                $baseScale,
                $fxRate,
            )->amount;
        }

        // Allocate baseTotal across [personalShare (if >0), ...participants] with Largest Remainder -> 0.0000 drift
        $weights = [];
        $hasPersonal = $personalShareDec->isPositive();
        if ($hasPersonal) {
            $weights[] = $personalShareDec->__toString();
        }
        foreach ($resolvedParticipants as $rp) {
            $weights[] = $rp['share_amount']->__toString();
        }

        $allocatedBase = array_values(
            $this->moneyMath->allocateByWeights(new MoneyValue($baseTotalStr, $baseCurrency, $baseScale), $weights),
        );
        $cursor = 0;
        $basePersonalStr = $hasPersonal ? $allocatedBase[$cursor++]->amount : '0.0000';

        $baseReimbTotalDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $participantBaseAmounts = [];
        foreach ($resolvedParticipants as $idx => $rp) {
            $bAmt = $allocatedBase[$cursor++]->amount;
            $participantBaseAmounts[$idx] = $bAmt;
            $baseReimbTotalDec = $baseReimbTotalDec->plus(BigDecimal::of($bAmt))->toScale(4, RoundingMode::HalfUp);
        }

        $receivableLedger = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::SHARED_EXPENSE_RECEIVABLE);
        $description = (string) $data['description'];

        $lines = [];
        if ($hasPersonal) {
            $lines[] = new JournalLineDraft(
                ledgerAccountId: $category->ledger_account_id,
                direction: NormalBalance::DEBIT,
                nativeAmount: $personalShareDec->__toString(),
                currencyCode: $currencyCode,
                fxRateOverride: $fxRate,
                memo: "Personal share: {$description}",
                baseAmountOverride: $basePersonalStr,
            );
        }
        $lines[] = new JournalLineDraft(
            ledgerAccountId: $receivableLedger->id,
            direction: NormalBalance::DEBIT,
            nativeAmount: $reimbursableDec->__toString(),
            currencyCode: $currencyCode,
            fxRateOverride: $fxRate,
            memo: "Reimbursable share: {$description}",
            baseAmountOverride: $baseReimbTotalDec->__toString(),
        );
        $lines[] = new JournalLineDraft(
            ledgerAccountId: $account->ledger_account_id,
            direction: NormalBalance::CREDIT,
            nativeAmount: $totalDec->__toString(),
            currencyCode: $currencyCode,
            fxRateOverride: $fxRate,
            memo: "Shared expense paid: {$description}",
            baseAmountOverride: $baseTotalStr,
        );

        $draft = new JournalPostingDraft(
            entryDate: $txnDate,
            description: $description,
            sourceType: 'shared_expense',
            sourceId: null,
            lines: $lines,
        );

        /** @var array{transaction: Transaction, expense_detail: ExpenseDetail, splits: list<SharedExpenseSplit>} $result */
        $result = DB::transaction(function () use (
            $user,
            $account,
            $category,
            $txnDate,
            $totalDec,
            $description,
            $draft,
            $data,
            $personalShareDec,
            $reimbursableDec,
            $resolvedParticipants,
            $participantBaseAmounts,
        ): array {
            $txn = $this->transactionPostingService->postCustomJournalTransaction(
                $user,
                new CustomDomainTransactionDto(
                    transactionType: TransactionType::EXPENSE,
                    financialAccountId: $account->id,
                    transactionDate: $txnDate,
                    amount: $totalDec->__toString(),
                    description: $description,
                    journalDraft: $draft,
                    sourceModule: 'shared_expense',
                    sourceRecordId: 0,
                    categoryId: $category->id,
                    payee: isset($data['payee']) ? (string) $data['payee'] : null,
                    notes: isset($data['notes']) ? (string) $data['notes'] : null,
                ),
            );

            /** @var ExpenseDetail $detail */
            $detail = ExpenseDetail::query()->create([
                'user_id' => $user->id,
                'transaction_id' => $txn->id,
                'merchant_id' => isset($data['merchant_id']) ? (int) $data['merchant_id'] : null,
                'expense_nature' => (string) ($data['expense_nature'] ?? ExpenseNature::VARIABLE->value),
                'is_essential' => array_key_exists('is_essential', $data) ? (bool) $data['is_essential'] : false,
                'is_business_activity' => array_key_exists('is_business_activity', $data) ? (bool) $data['is_business_activity'] : false,
                'is_tax_relevant' => array_key_exists('is_tax_relevant', $data) ? (bool) $data['is_tax_relevant'] : false,
                'is_reimbursable' => true,
                'personal_share_amount' => $personalShareDec->__toString(),
                'reimbursable_share_amount' => $reimbursableDec->__toString(),
            ]);

            $txn->forceFill(['source_record_id' => $detail->id])->save();

            $createdSplits = [];
            foreach ($resolvedParticipants as $idx => $rp) {
                /** @var SharedExpenseSplit $split */
                $split = SharedExpenseSplit::query()->create([
                    'user_id' => $user->id,
                    'transaction_id' => $txn->id,
                    'participant_name' => $rp['participant_name'],
                    'participant_contact' => $rp['participant_contact'],
                    'share_amount' => $rp['share_amount']->__toString(),
                    'reimbursed_amount' => '0.0000',
                    'base_share_amount' => $participantBaseAmounts[$idx],
                    'status' => SharedSplitStatus::PENDING,
                    'due_date' => $rp['due_date'],
                    'notes' => $rp['notes'],
                ]);
                $createdSplits[] = $split;
            }

            return [
                'transaction' => $txn->refresh(),
                'expense_detail' => $detail,
                'splits' => $createdSplits,
            ];
        });

        return $result;
    }

    public function forgive(User $user, SharedExpenseSplit $split, ?string $reason = null): SharedExpenseSplit
    {
        if (in_array($split->status, [SharedSplitStatus::SETTLED, SharedSplitStatus::FORGIVEN], true)) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'This shared expense split is already settled or forgiven.',
                409,
            );
        }

        return DB::transaction(function () use ($user, $split, $reason): SharedExpenseSplit {
            /** @var SharedExpenseSplit $locked */
            $locked = SharedExpenseSplit::query()
                ->withoutTenantScope()
                ->with('transaction.category')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($split->id);

            $remaining = BigDecimal::of($locked->share_amount)
                ->minus(BigDecimal::of($locked->reimbursed_amount))
                ->toScale(4, RoundingMode::HalfUp);

            if ($remaining->isPositive()) {
                $txn = $locked->transaction;
                $currencyCode = $txn->currency_code;
                $fxRate = $txn->fx_rate_to_base;
                $baseCurrency = $txn->base_currency_code;
                $baseScale = (int) (Currency::query()->where('code', $baseCurrency)->value('decimal_digits') ?? 2);
                $nativeScale = (int) (Currency::query()->where('code', $currencyCode)->value('decimal_digits') ?? 2);

                $baseRemaining = $currencyCode === $baseCurrency
                    ? $remaining->__toString()
                    : $this->moneyMath->convert(
                        new MoneyValue($remaining->__toString(), $currencyCode, $nativeScale),
                        $baseCurrency,
                        $baseScale,
                        $fxRate,
                    )->amount;

                $expenseLedgerId = $txn->category !== null
                    ? $txn->category->ledger_account_id
                    : $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::TRANSFER_FEE_EXPENSE)->id;
                $receivableLedgerId = $this->ledgerProvisioner->getSystemAccount($user, SystemLedgerKey::SHARED_EXPENSE_RECEIVABLE)->id;

                $this->ledgerPostingService->post($user, new JournalPostingDraft(
                    entryDate: Carbon::today()->toDateString(),
                    description: "Forgiven shared split: {$locked->participant_name}".($reason ? " ({$reason})" : ''),
                    sourceType: 'shared_expense_forgive',
                    sourceId: $locked->id,
                    lines: [
                        new JournalLineDraft(
                            ledgerAccountId: $expenseLedgerId,
                            direction: NormalBalance::DEBIT,
                            nativeAmount: $remaining->__toString(),
                            currencyCode: $currencyCode,
                            fxRateOverride: $fxRate,
                            memo: "Write-off uncollectible share from {$locked->participant_name}",
                            baseAmountOverride: $baseRemaining,
                        ),
                        new JournalLineDraft(
                            ledgerAccountId: $receivableLedgerId,
                            direction: NormalBalance::CREDIT,
                            nativeAmount: $remaining->__toString(),
                            currencyCode: $currencyCode,
                            fxRateOverride: $fxRate,
                            memo: "Clear receivable for {$locked->participant_name}",
                            baseAmountOverride: $baseRemaining,
                        ),
                    ],
                ));
            }

            $locked->update([
                'status' => SharedSplitStatus::FORGIVEN,
                'notes' => $reason !== null && trim($reason) !== '' ? trim($reason) : $locked->notes,
            ]);

            return $locked->refresh()->load('transaction');
        });
    }
}
