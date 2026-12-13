<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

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
use Illuminate\Support\Facades\Cache;

class AccountSummaryService
{
    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
    ) {}

    public static function cacheKey(int $userId): string
    {
        return sprintf('finora:u:%d:accounts:summary', $userId);
    }

    public function invalidateForUser(int $userId): void
    {
        Cache::forget(self::cacheKey($userId));
    }

    /**
     * @return array<string, mixed>
     */
    public function getSummary(User $user): array
    {
        /** @var array<string, mixed> $summary */
        $summary = Cache::remember(
            self::cacheKey($user->id),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->computeSummary($user),
        );

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function computeSummary(User $user): array
    {
        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        /** @var array<string, int> $currencyScales */
        $currencyScales = Currency::query()
            ->pluck('decimal_digits', 'code')
            ->map(static fn ($d): int => (int) $d)
            ->all();
        $baseScale = $currencyScales[$baseCurrencyCode] ?? 2;

        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->get();

        $totalLiquidCash = BigDecimal::zero();
        $totalFixedDeposits = BigDecimal::zero();
        $totalInvestmentCash = BigDecimal::zero();
        $totalCreditCardDebt = BigDecimal::zero();
        $netWorthAssets = BigDecimal::zero();
        $netWorthLiabilities = BigDecimal::zero();
        $budgetablePool = BigDecimal::zero();

        /** @var array<string, array{count: int, total_base: BigDecimal}> $byType */
        $byType = [];
        /** @var array<string, array{count: int, total_native: BigDecimal}> $byCurrency */
        $byCurrency = [];
        /** @var list<array{account_id: int, account_name: string, currency_code: string, message: string}> $fxWarnings */
        $fxWarnings = [];

        $today = now()->toDateString();

        foreach ($accounts as $account) {
            $nativeBal = BigDecimal::of($account->current_balance);
            $currency = $account->currency_code;

            if (! isset($byCurrency[$currency])) {
                $byCurrency[$currency] = ['count' => 0, 'total_native' => BigDecimal::zero()];
            }
            $byCurrency[$currency]['count']++;
            $byCurrency[$currency]['total_native'] = $byCurrency[$currency]['total_native']->plus($nativeBal);

            $baseBal = null;
            if ($currency === $baseCurrencyCode) {
                $baseBal = $nativeBal;
            } else {
                try {
                    $fx = $this->fxResolver->resolve($user->id, $currency, $baseCurrencyCode, $today);
                    $converted = $this->moneyMath->convert(
                        new MoneyValue($account->current_balance, $currency, $currencyScales[$currency] ?? 2),
                        $baseCurrencyCode,
                        $baseScale,
                        $fx->rate,
                    );
                    $baseBal = BigDecimal::of($converted->amount);
                } catch (FxRateUnavailableException) {
                    $fxWarnings[] = [
                        'account_id' => $account->id,
                        'account_name' => $account->name,
                        'currency_code' => $currency,
                        'message' => sprintf(
                            'Missing exchange rate %s -> %s; "%s" excluded from base-currency totals.',
                            $currency,
                            $baseCurrencyCode,
                            $account->name,
                        ),
                    ];

                    continue;
                }
            }

            $typeKey = $account->account_type->value;
            if (! isset($byType[$typeKey])) {
                $byType[$typeKey] = ['count' => 0, 'total_base' => BigDecimal::zero()];
            }
            $byType[$typeKey]['count']++;
            $byType[$typeKey]['total_base'] = $byType[$typeKey]['total_base']->plus($baseBal);

            if ($account->account_type === AccountType::CREDIT_CARD) {
                $totalCreditCardDebt = $totalCreditCardDebt->plus($baseBal);
                if ($account->include_in_net_worth) {
                    $netWorthLiabilities = $netWorthLiabilities->plus($baseBal);
                }

                continue;
            }

            if ($account->account_type === AccountType::FIXED_DEPOSIT) {
                $totalFixedDeposits = $totalFixedDeposits->plus($baseBal);
            } elseif ($account->account_type === AccountType::INVESTMENT) {
                $totalInvestmentCash = $totalInvestmentCash->plus($baseBal);
            } elseif ($account->is_liquid) {
                $totalLiquidCash = $totalLiquidCash->plus($baseBal);
            }

            if ($account->include_in_net_worth) {
                $netWorthAssets = $netWorthAssets->plus($baseBal);
            }

            if ($account->is_liquid && $account->include_in_budget_pool) {
                $budgetablePool = $budgetablePool->plus($baseBal);
            }
        }

        $netPosition = $netWorthAssets->minus($netWorthLiabilities);

        $formattedByType = [];
        foreach ($byType as $type => $row) {
            $formattedByType[$type] = [
                'count' => $row['count'],
                'total_base' => (string) $row['total_base']->toScale(4, RoundingMode::HalfUp),
            ];
        }

        $formattedByCurrency = [];
        foreach ($byCurrency as $code => $row) {
            $formattedByCurrency[$code] = [
                'count' => $row['count'],
                'total_native' => (string) $row['total_native']->toScale(4, RoundingMode::HalfUp),
            ];
        }

        return [
            'base_currency_code' => $baseCurrencyCode,
            'active_account_count' => $accounts->count(),
            'total_liquid_cash_base' => (string) $totalLiquidCash->toScale(4, RoundingMode::HalfUp),
            'total_fixed_deposits_base' => (string) $totalFixedDeposits->toScale(4, RoundingMode::HalfUp),
            'total_investment_cash_base' => (string) $totalInvestmentCash->toScale(4, RoundingMode::HalfUp),
            'total_credit_card_debt_base' => (string) $totalCreditCardDebt->toScale(4, RoundingMode::HalfUp),
            'net_account_position_base' => (string) $netPosition->toScale(4, RoundingMode::HalfUp),
            'budgetable_liquid_pool_base' => (string) $budgetablePool->toScale(4, RoundingMode::HalfUp),
            'by_type' => $formattedByType,
            'by_currency' => $formattedByCurrency,
            'fx_warnings' => $fxWarnings,
        ];
    }
}
