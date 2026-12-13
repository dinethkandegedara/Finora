<?php

declare(strict_types=1);

namespace App\Shared\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final readonly class MoneyValue
{
    public string $amount;

    public string $currencyCode;

    public int $minorUnitScale;

    public function __construct(
        string $amount,
        string $currencyCode,
        int $minorUnitScale = 2,
    ) {
        if ($minorUnitScale < 0 || $minorUnitScale > 4) {
            throw new InvalidMonetaryAmountException('minorUnitScale must be between 0 and 4.');
        }

        $code = strtoupper(trim($currencyCode));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw new InvalidMonetaryAmountException('currencyCode must be a 3-letter ISO-4217 code.');
        }

        $normalized = MoneyMathService::normalizeDecimal($amount, 4);

        $this->amount = $normalized;
        $this->currencyCode = $code;
        $this->minorUnitScale = $minorUnitScale;
    }

    public static function zero(string $currencyCode, int $minorUnitScale = 2): self
    {
        return new self('0.0000', $currencyCode, $minorUnitScale);
    }

    public function toDecimal(): BigDecimal
    {
        return BigDecimal::of($this->amount);
    }

    public function toDisplayString(): string
    {
        return (string) $this->toDecimal()->toScale($this->minorUnitScale, RoundingMode::HalfUp);
    }

    public function isZero(): bool
    {
        return $this->toDecimal()->isZero();
    }

    public function isPositive(): bool
    {
        return $this->toDecimal()->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->toDecimal()->isNegative();
    }

    public function abs(): self
    {
        return new self(
            (string) $this->toDecimal()->abs()->toScale(4, RoundingMode::HalfUp),
            $this->currencyCode,
            $this->minorUnitScale,
        );
    }

    public function negate(): self
    {
        return new self(
            (string) $this->toDecimal()->negated()->toScale(4, RoundingMode::HalfUp),
            $this->currencyCode,
            $this->minorUnitScale,
        );
    }

    public function equals(self $other): bool
    {
        return $this->currencyCode === $other->currencyCode
            && $this->toDecimal()->compareTo($other->toDecimal()) === 0;
    }
}
