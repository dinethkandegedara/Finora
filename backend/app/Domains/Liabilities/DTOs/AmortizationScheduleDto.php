<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\DTOs;

final readonly class AmortizationScheduleDto
{
    /**
     * @param  list<array{
     *     installment_number: int,
     *     due_date: string,
     *     opening_principal: string,
     *     scheduled_principal: string,
     *     scheduled_interest: string,
     *     scheduled_fees: string,
     *     scheduled_total: string,
     *     closing_principal: string
     * }>  $installments
     * @param  array{
     *     total_principal: string,
     *     total_interest: string,
     *     total_fees: string,
     *     total_payable: string,
     *     periodic_installment: string,
     *     monthly_irr_percent: string|null,
     *     nominal_apr_percent: string|null,
     *     effective_apr_percent: string|null
     * }  $summary
     */
    public function __construct(
        public array $installments,
        public array $summary,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'summary' => $this->summary,
            'installments' => $this->installments,
        ];
    }
}
