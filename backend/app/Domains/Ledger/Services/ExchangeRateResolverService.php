<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Ledger\DTOs\FxResolutionResult;
use App\Domains\Ledger\Exceptions\FxRateUnavailableException;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Shared\Money\InvalidMonetaryAmountException;
use App\Shared\Money\MoneyMathService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class ExchangeRateResolverService
{
    public function resolve(
        int $userId,
        string $fromCurrency,
        string $toCurrency,
        string $date,
        ?string $manualOverride = null,
    ): FxResolutionResult {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));

        if ($from === $to) {
            return new FxResolutionResult($from, $to, '1.0000000000', $date, 'identity', false);
        }

        if ($manualOverride !== null && trim($manualOverride) !== '') {
            $normalized = MoneyMathService::normalizeDecimal($manualOverride, 10);
            if (! BigDecimal::of($normalized)->isPositive()) {
                throw new InvalidMonetaryAmountException('Manual FX rate must be strictly greater than zero.');
            }

            return new FxResolutionResult($from, $to, $normalized, $date, 'manual_override', false);
        }

        // Direct lookup: user exact -> system exact -> user prior -> system prior
        $direct = $this->findRate($userId, $from, $to, $date);
        if ($direct !== null) {
            return new FxResolutionResult(
                $from,
                $to,
                MoneyMathService::normalizeDecimal($direct->rate, 10),
                $direct->rate_date,
                $direct->user_id !== null ? 'user_manual' : 'system_feed',
                false,
            );
        }

        // Inverse lookup: to -> from
        $inverse = $this->findRate($userId, $to, $from, $date);
        if ($inverse !== null) {
            $inverseRate = BigDecimal::one()
                ->dividedBy(BigDecimal::of($inverse->rate), 10, RoundingMode::HalfUp);

            return new FxResolutionResult(
                $from,
                $to,
                (string) $inverseRate,
                $inverse->rate_date,
                $inverse->user_id !== null ? 'user_manual_inverse' : 'system_feed_inverse',
                true,
            );
        }

        throw new FxRateUnavailableException($from, $to, $date);
    }

    private function findRate(int $userId, string $from, string $to, string $date): ?ExchangeRate
    {
        // 1. User exact date
        $userExact = ExchangeRate::query()
            ->where('user_id', $userId)
            ->where('from_currency_code', $from)
            ->where('to_currency_code', $to)
            ->where('rate_date', $date)
            ->first();
        if ($userExact !== null) {
            return $userExact;
        }

        // 2. System exact date
        $systemExact = ExchangeRate::query()
            ->whereNull('user_id')
            ->where('from_currency_code', $from)
            ->where('to_currency_code', $to)
            ->where('rate_date', $date)
            ->first();
        if ($systemExact !== null) {
            return $systemExact;
        }

        // 3. Latest prior user rate <= date
        $userPrior = ExchangeRate::query()
            ->where('user_id', $userId)
            ->where('from_currency_code', $from)
            ->where('to_currency_code', $to)
            ->where('rate_date', '<=', $date)
            ->orderByDesc('rate_date')
            ->first();
        if ($userPrior !== null) {
            return $userPrior;
        }

        // 4. Latest prior system rate <= date
        return ExchangeRate::query()
            ->whereNull('user_id')
            ->where('from_currency_code', $from)
            ->where('to_currency_code', $to)
            ->where('rate_date', '<=', $date)
            ->orderByDesc('rate_date')
            ->first();
    }
}
