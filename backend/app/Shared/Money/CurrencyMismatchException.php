<?php

declare(strict_types=1);

namespace App\Shared\Money;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;

class CurrencyMismatchException extends FinoraDomainException
{
    public function __construct(string $leftCurrency, string $rightCurrency)
    {
        parent::__construct(
            ErrorCode::CURRENCY_MISMATCH,
            sprintf('Currency mismatch: cannot combine %s and %s without FX conversion.', $leftCurrency, $rightCurrency),
            422,
        );
    }
}
