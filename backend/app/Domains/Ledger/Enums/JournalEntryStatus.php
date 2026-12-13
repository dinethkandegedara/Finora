<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum JournalEntryStatus: string
{
    case POSTED = 'posted';
    case REVERSED = 'reversed';
}
