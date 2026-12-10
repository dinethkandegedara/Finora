<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use App\Shared\Enums\ErrorCode;
use RuntimeException;
use Throwable;

class FinoraDomainException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
