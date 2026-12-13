<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

use App\Domains\Ledger\Enums\NormalBalance;

final readonly class JournalLineDraft
{
    public function __construct(
        public int $ledgerAccountId,
        public NormalBalance $direction,
        public string $nativeAmount,
        public string $currencyCode,
        public ?string $fxRateOverride = null,
        public ?string $memo = null,
        public ?string $baseAmountOverride = null,
    ) {}
}
