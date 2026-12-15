<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\DTOs;

final readonly class InterestAccrualDto
{
    /**
     * @param  array<string, mixed>  $breakdown
     */
    public function __construct(
        public string $interestAmount,
        public int $actualDays,
        public int $effectiveDays,
        public string $feesAmount = '0.00',
        public ?string $monthlyIrrPercent = null,
        public ?string $nominalAprPercent = null,
        public ?string $effectiveAprPercent = null,
        public array $breakdown = [],
    ) {}
}
