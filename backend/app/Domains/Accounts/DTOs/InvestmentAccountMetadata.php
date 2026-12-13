<?php

declare(strict_types=1);

namespace App\Domains\Accounts\DTOs;

final readonly class InvestmentAccountMetadata
{
    public function __construct(
        public ?string $brokerName = null,
        public string $accountSubtype = 'mixed',
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            brokerName: isset($raw['broker_name']) && is_string($raw['broker_name']) ? trim($raw['broker_name']) : null,
            accountSubtype: isset($raw['account_subtype']) && is_string($raw['account_subtype']) ? $raw['account_subtype'] : 'mixed',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'broker_name' => $this->brokerName,
            'account_subtype' => $this->accountSubtype,
        ], static fn ($v): bool => $v !== null);
    }
}
