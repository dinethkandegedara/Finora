<?php

declare(strict_types=1);

namespace App\Domains\Accounts\DTOs;

final readonly class FixedDepositMetadata
{
    public function __construct(
        public ?string $interestRate = null,
        public string $compoundingFrequency = 'at_maturity',
        public ?string $startDate = null,
        public ?string $maturityDate = null,
        public bool $autoRenew = false,
        public ?string $earlyWithdrawalPenaltyPercent = null,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            interestRate: isset($raw['interest_rate']) && is_string($raw['interest_rate']) ? trim($raw['interest_rate']) : null,
            compoundingFrequency: isset($raw['compounding_frequency']) && is_string($raw['compounding_frequency']) ? $raw['compounding_frequency'] : 'at_maturity',
            startDate: isset($raw['start_date']) && is_string($raw['start_date']) ? $raw['start_date'] : null,
            maturityDate: isset($raw['maturity_date']) && is_string($raw['maturity_date']) ? $raw['maturity_date'] : null,
            autoRenew: (bool) ($raw['auto_renew'] ?? false),
            earlyWithdrawalPenaltyPercent: isset($raw['early_withdrawal_penalty_percent']) && is_string($raw['early_withdrawal_penalty_percent']) ? trim($raw['early_withdrawal_penalty_percent']) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'interest_rate' => $this->interestRate,
            'compounding_frequency' => $this->compoundingFrequency,
            'start_date' => $this->startDate,
            'maturity_date' => $this->maturityDate,
            'auto_renew' => $this->autoRenew,
            'early_withdrawal_penalty_percent' => $this->earlyWithdrawalPenaltyPercent,
        ], static fn ($v): bool => $v !== null);
    }
}
