<?php

declare(strict_types=1);

namespace App\Domains\Accounts\DTOs;

final readonly class CreditCardMetadata
{
    public function __construct(
        public ?string $creditLimit = null,
        public ?int $statementDay = null,
        public ?int $paymentDueDay = null,
        public ?string $minimumPaymentPercent = null,
        public ?string $aprRate = null,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            creditLimit: isset($raw['credit_limit']) && is_string($raw['credit_limit']) ? trim($raw['credit_limit']) : null,
            statementDay: isset($raw['statement_day']) ? (int) $raw['statement_day'] : null,
            paymentDueDay: isset($raw['payment_due_day']) ? (int) $raw['payment_due_day'] : null,
            minimumPaymentPercent: isset($raw['minimum_payment_percent']) && is_string($raw['minimum_payment_percent']) ? trim($raw['minimum_payment_percent']) : null,
            aprRate: isset($raw['apr_rate']) && is_string($raw['apr_rate']) ? trim($raw['apr_rate']) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'credit_limit' => $this->creditLimit,
            'statement_day' => $this->statementDay,
            'payment_due_day' => $this->paymentDueDay,
            'minimum_payment_percent' => $this->minimumPaymentPercent,
            'apr_rate' => $this->aprRate,
        ], static fn ($v): bool => $v !== null);
    }
}
