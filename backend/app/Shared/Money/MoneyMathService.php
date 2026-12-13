<?php

declare(strict_types=1);

namespace App\Shared\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;

class MoneyMathService
{
    private const MAX_INPUT_LENGTH = 30;

    private const INTERNAL_FX_SCALE = 10;

    public static function normalizeDecimal(string $raw, int $targetScale = 4): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '' || strlen($trimmed) > self::MAX_INPUT_LENGTH) {
            throw new InvalidMonetaryAmountException('Monetary amount is empty or exceeds maximum length.');
        }

        // Strictly reject scientific notation (1e5, 1E-2), NaN, INF, commas, or non-decimal chars
        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/', $trimmed) !== 1) {
            throw new InvalidMonetaryAmountException(sprintf('Malformed decimal amount: "%s".', $trimmed));
        }

        return (string) BigDecimal::of($trimmed)->toScale($targetScale, RoundingMode::HalfUp);
    }

    public function parseDecimalString(string $raw, int $maxScale = 4): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '' || strlen($trimmed) > self::MAX_INPUT_LENGTH) {
            throw new InvalidMonetaryAmountException('Monetary amount is empty or exceeds maximum length.');
        }

        if (preg_match('/^[+-]?\d+(?:\.(\d+))?$/', $trimmed, $matches) !== 1) {
            throw new InvalidMonetaryAmountException(sprintf('Malformed decimal string: "%s".', $trimmed));
        }

        $fractionalDigits = isset($matches[1]) ? strlen($matches[1]) : 0;
        if ($fractionalDigits > $maxScale) {
            throw new InvalidMonetaryAmountException(
                sprintf('Decimal precision (%d) exceeds maximum allowed scale (%d).', $fractionalDigits, $maxScale),
            );
        }

        return (string) BigDecimal::of($trimmed)->toScale($maxScale, RoundingMode::HalfUp);
    }

    public function add(MoneyValue $a, MoneyValue $b): MoneyValue
    {
        $this->assertSameCurrency($a, $b);

        $sum = $a->toDecimal()->plus($b->toDecimal())->toScale(4, RoundingMode::HalfUp);

        return new MoneyValue((string) $sum, $a->currencyCode, $a->minorUnitScale);
    }

    public function subtract(MoneyValue $a, MoneyValue $b): MoneyValue
    {
        $this->assertSameCurrency($a, $b);

        $diff = $a->toDecimal()->minus($b->toDecimal())->toScale(4, RoundingMode::HalfUp);

        return new MoneyValue((string) $diff, $a->currencyCode, $a->minorUnitScale);
    }

    public function multiply(MoneyValue $a, string $multiplier, ?int $scale = null): MoneyValue
    {
        $parsedMultiplier = self::normalizeDecimal($multiplier, self::INTERNAL_FX_SCALE);
        $roundScale = $scale ?? $a->minorUnitScale;

        $product = $a->toDecimal()
            ->multipliedBy(BigDecimal::of($parsedMultiplier))
            ->toScale($roundScale, RoundingMode::HalfUp)
            ->toScale(4, RoundingMode::HalfUp);

        return new MoneyValue((string) $product, $a->currencyCode, $a->minorUnitScale);
    }

    public function convert(
        MoneyValue $source,
        string $targetCurrency,
        int $targetScale,
        string $fxRate,
    ): MoneyValue {
        $parsedRate = self::normalizeDecimal($fxRate, self::INTERNAL_FX_SCALE);
        $rateDec = BigDecimal::of($parsedRate);

        if (! $rateDec->isPositive()) {
            throw new InvalidMonetaryAmountException('FX rate must be strictly greater than zero.');
        }

        // Multiply at high internal precision, then round ONCE HALF_UP to targetScale
        $converted = $source->toDecimal()
            ->multipliedBy($rateDec)
            ->toScale(self::INTERNAL_FX_SCALE, RoundingMode::HalfUp)
            ->toScale($targetScale, RoundingMode::HalfUp)
            ->toScale(4, RoundingMode::HalfUp);

        return new MoneyValue((string) $converted, $targetCurrency, $targetScale);
    }

    /**
     * @return list<MoneyValue>
     */
    public function allocateEqual(MoneyValue $total, int $parts): array
    {
        if ($parts <= 0) {
            throw new InvalidMonetaryAmountException('Allocation parts must be a positive integer.');
        }

        $weights = array_fill(0, $parts, '1');

        return array_values($this->allocateByWeights($total, $weights));
    }

    /**
     * Hamilton / Largest Remainder Method guaranteeing SUM(allocated) === $total at minorUnitScale.
     *
     * @param  array<int|string, string>  $weights
     * @return array<int|string, MoneyValue>
     */
    public function allocateByWeights(MoneyValue $total, array $weights): array
    {
        if ($weights === []) {
            throw new InvalidMonetaryAmountException('Allocation weights cannot be empty.');
        }

        $parsedWeights = [];
        $weightSum = BigDecimal::zero();

        foreach ($weights as $key => $rawWeight) {
            $normalized = self::normalizeDecimal($rawWeight, self::INTERNAL_FX_SCALE);
            $w = BigDecimal::of($normalized);
            if (! $w->isPositive()) {
                throw new InvalidMonetaryAmountException('All allocation weights must be strictly positive.');
            }
            $parsedWeights[$key] = $w;
            $weightSum = $weightSum->plus($w);
        }

        $scale = $total->minorUnitScale;
        $isNegative = $total->isNegative();
        $absRounded = $total->toDecimal()->abs()->toScale($scale, RoundingMode::HalfUp);
        $totalMinorUnits = $absRounded->getUnscaledValue();

        $floors = [];
        $remainders = [];
        $allocatedSum = BigInteger::zero();
        $index = 0;

        foreach ($parsedWeights as $key => $w) {
            $exact = BigDecimal::of($totalMinorUnits)
                ->multipliedBy($w)
                ->dividedBy($weightSum, 12, RoundingMode::Down);

            $floorInt = $exact->toScale(0, RoundingMode::Down)->getUnscaledValue();
            $remainder = $exact->minus(BigDecimal::of($floorInt));

            $floors[$key] = $floorInt;
            $remainders[] = [
                'key' => $key,
                'remainder' => $remainder,
                'index' => $index++,
            ];
            $allocatedSum = $allocatedSum->plus($floorInt);
        }

        $leftover = $totalMinorUnits->minus($allocatedSum)->toInt();

        // Deterministic sort: highest remainder first; ties broken by original key order
        usort($remainders, static function (array $left, array $right): int {
            $cmp = $right['remainder']->compareTo($left['remainder']);

            return $cmp !== 0 ? $cmp : ($left['index'] <=> $right['index']);
        });

        for ($i = 0; $i < $leftover; $i++) {
            $winnerKey = $remainders[$i]['key'];
            $floors[$winnerKey] = $floors[$winnerKey]->plus(1);
        }

        $result = [];
        foreach ($parsedWeights as $key => $_) {
            $minor = $floors[$key];
            if ($isNegative) {
                $minor = $minor->negated();
            }
            $dec = BigDecimal::ofUnscaledValue($minor, $scale)->toScale(4, RoundingMode::HalfUp);
            $result[$key] = new MoneyValue((string) $dec, $total->currencyCode, $scale);
        }

        return $result;
    }

    private function assertSameCurrency(MoneyValue $a, MoneyValue $b): void
    {
        if ($a->currencyCode !== $b->currencyCode) {
            throw new CurrencyMismatchException($a->currencyCode, $b->currencyCode);
        }
    }
}
