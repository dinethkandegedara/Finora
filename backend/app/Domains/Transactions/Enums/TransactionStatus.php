<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum TransactionStatus: string
{
    case POSTED = 'posted';
    case VOIDED = 'voided';
}
