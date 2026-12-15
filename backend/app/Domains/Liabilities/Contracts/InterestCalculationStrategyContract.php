<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Contracts;

use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;

interface InterestCalculationStrategyContract
{
    public function accrueInterest(
        LiabilityTermsDto $terms,
        string $principal,
        string $fromDate,
        string $toDate,
    ): InterestAccrualDto;

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string;
}
