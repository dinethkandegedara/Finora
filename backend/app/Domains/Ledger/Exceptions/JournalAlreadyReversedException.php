<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;

class JournalAlreadyReversedException extends FinoraDomainException
{
    public function __construct(string $entryNumber)
    {
        parent::__construct(
            ErrorCode::JOURNAL_ALREADY_REVERSED,
            sprintf('Journal entry %s has already been reversed and cannot be reversed again.', $entryNumber),
            409,
        );
    }
}
