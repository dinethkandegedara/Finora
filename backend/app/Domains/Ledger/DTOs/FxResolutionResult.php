<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

final readonly class FxResolutionResult
{
    public function __construct(
        public string $fromCurrency,
        public string $toCurrency,
        public string $rate,
        public string $rateDate,
        public string $source,
        public bool $isInverse = false,
    ) {}
}
