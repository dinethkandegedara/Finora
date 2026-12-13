<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

use App\Domains\Accounts\DTOs\CreditCardMetadata;
use App\Domains\Accounts\DTOs\FixedDepositMetadata;
use App\Domains\Accounts\DTOs\InvestmentAccountMetadata;
use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Exceptions\FxRateUnavailableException;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Reference\Models\Currency;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class AccountMetricsService
{
    public function __construct(
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * Strips unknown keys from account metadata JSON based on account type.
     *
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    public function sanitizeMetadata(AccountType $type, ?array $raw): ?array
    {
        if ($raw === null || $raw === []) {
            return null;
        }

        $sanitized = match ($type) {
            AccountType::CREDIT_CARD => CreditCardMetadata::fromArray($raw)->toArray(),
            AccountType::FIXED_DEPOSIT => FixedDepositMetadata::fromArray($raw)->toArray(),
            AccountType::INVESTMENT => InvestmentAccountMetadata::fromArray($raw)->toArray(),
            default => [],
        };

        return $sanitized !== [] ? $sanitized : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function computeMetrics(User $user, FinancialAccount $account): array
    {
        $metrics = [];

        if ($account->account_type === AccountType::CREDIT_CARD && is_array($account->metadata)) {
            $cc = CreditCardMetadata::fromArray($account->metadata);
            if ($cc->creditLimit !== null) {
                $limit = BigDecimal::of(MoneyMathService::normalizeDecimal($cc->creditLimit, 4));
                $balance = BigDecimal::of($account->current_balance);

                if ($limit->isPositive()) {
                    $available = $limit->minus($balance);
                    if ($available->isNegative()) {
                        $available = BigDecimal::zero();
                    }

                    $utilization = $balance
                        ->multipliedBy(100)
                        ->dividedBy($limit, 2, RoundingMode::HalfUp);

                    $metrics['credit_limit'] = (string) $limit->toScale(4, RoundingMode::HalfUp);
                    $metrics['available_credit'] = (string) $available->toScale(4, RoundingMode::HalfUp);
                    $metrics['utilization_percent'] = (string) $utilization;
                } else {
                    $metrics['credit_limit'] = '0.0000';
                    $metrics['available_credit'] = '0.0000';
                    $metrics['utilization_percent'] = '0.00';
                }
            }
        }

        if ($account->account_type === AccountType::FIXED_DEPOSIT && is_array($account->metadata)) {
            $fd = FixedDepositMetadata::fromArray($account->metadata);
            if ($fd->maturityDate !== null) {
                $today = Carbon::today();
                $maturity = Carbon::parse($fd->maturityDate);
                $metrics['days_to_maturity'] = max(0, (int) $today->diffInDays($maturity, false));

                if ($fd->interestRate !== null && $fd->startDate !== null) {
                    $start = Carbon::parse($fd->startDate);
                    $termDays = max(0, (int) $start->diffInDays($maturity, false));
                    $principal = BigDecimal::of($account->current_balance);
                    $annualRate = BigDecimal::of(MoneyMathService::normalizeDecimal($fd->interestRate, 6))
                        ->dividedBy(100, 10, RoundingMode::HalfUp);

                    // Deterministic simple-interest maturity estimate: P * (1 + r * (days / 365))
                    $interest = $principal
                        ->multipliedBy($annualRate)
                        ->multipliedBy($termDays)
                        ->dividedBy(365, 4, RoundingMode::HalfUp);

                    $metrics['estimated_maturity_value'] = (string) $principal->plus($interest)->toScale(4, RoundingMode::HalfUp);
                }
            }
        }

        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        if ($account->currency_code !== $baseCurrencyCode) {
            try {
                $fx = $this->fxResolver->resolve($user->id, $account->currency_code, $baseCurrencyCode, now()->toDateString());
                $nativeScale = (int) (Currency::query()->where('code', $account->currency_code)->value('decimal_digits') ?? 2);
                $baseScale = (int) (Currency::query()->where('code', $baseCurrencyCode)->value('decimal_digits') ?? 2);

                $converted = $this->moneyMath->convert(
                    new MoneyValue($account->current_balance, $account->currency_code, $nativeScale),
                    $baseCurrencyCode,
                    $baseScale,
                    $fx->rate,
                );

                $metrics['base_currency_code'] = $baseCurrencyCode;
                $metrics['current_base_equivalent'] = $converted->amount;
                $metrics['fx_rate_used'] = $fx->rate;
                $metrics['fx_rate_missing'] = false;
            } catch (FxRateUnavailableException) {
                $metrics['base_currency_code'] = $baseCurrencyCode;
                $metrics['current_base_equivalent'] = null;
                $metrics['fx_rate_used'] = null;
                $metrics['fx_rate_missing'] = true;
            }
        }

        return $metrics;
    }
}
