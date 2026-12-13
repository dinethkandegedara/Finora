<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;

class FxRateUnavailableException extends FinoraDomainException
{
    public function __construct(string $fromCurrency, string $toCurrency, string $date)
    {
        parent::__construct(
            ErrorCode::FX_RATE_UNAVAILABLE,
            sprintf(
                'No exchange rate found for %s -> %s on or before %s. Please provide a manual exchange rate.',
                $fromCurrency,
                $toCurrency,
                $date,
            ),
            422,
            ['fx_rate_to_base' => ['A manual exchange rate is required for this currency pair and date.']],
        );
    }
}
