<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\DTOs;

use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Domains\Liabilities\Models\Liability;

final readonly class LiabilityTermsDto
{
    /**
     * @param  array<string, mixed>|null  $customRuleConfig
     */
    public function __construct(
        public InterestConvention $interestConvention,
        public string $principalOriginal,
        public string $interestRate,
        public DayCountBasis $dayCountBasis = DayCountBasis::ACT_365,
        public CompoundingFrequency $compoundingFrequency = CompoundingFrequency::MONTHLY,
        public RatePeriod $ratePeriod = RatePeriod::ANNUAL,
        public PaymentFrequency $paymentFrequency = PaymentFrequency::MONTHLY,
        public ?int $termPeriods = null,
        public int $currencyScale = 2,
        public ?array $customRuleConfig = null,
    ) {}

    public static function fromModel(Liability $liability, int $currencyScale = 2): self
    {
        return new self(
            interestConvention: $liability->interest_convention,
            principalOriginal: $liability->principal_original,
            interestRate: $liability->interest_rate,
            dayCountBasis: $liability->day_count_basis,
            compoundingFrequency: $liability->compounding_frequency,
            ratePeriod: $liability->rate_period,
            paymentFrequency: $liability->payment_frequency,
            termPeriods: $liability->term_periods,
            currencyScale: $currencyScale,
            customRuleConfig: $liability->custom_rule_config,
        );
    }
}
