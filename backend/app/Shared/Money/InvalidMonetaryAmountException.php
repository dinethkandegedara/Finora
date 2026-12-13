<?php

declare(strict_types=1);

namespace App\Shared\Money;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;

class InvalidMonetaryAmountException extends FinoraDomainException
{
    public function __construct(string $message = 'Invalid monetary amount.')
    {
        parent::__construct(ErrorCode::INVALID_MONETARY_AMOUNT, $message, 422);
    }
}
