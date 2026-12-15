<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Controllers;

use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Domains\Liabilities\Services\AmortizationScheduleService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class LiabilityController
{
    public function __construct(
        private readonly AmortizationScheduleService $scheduleService,
    ) {}

    public function previewSchedule(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'principal_original' => ['required', 'numeric', 'gt:0'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:500'],
            'interest_convention' => ['required', 'string', Rule::in(InterestConvention::values())],
            'day_count_basis' => ['sometimes', 'string', Rule::in(DayCountBasis::values())],
            'compounding_frequency' => ['sometimes', 'string', Rule::in(CompoundingFrequency::values())],
            'rate_period' => ['sometimes', 'string', Rule::in(RatePeriod::values())],
            'payment_frequency' => ['sometimes', 'string', Rule::in(PaymentFrequency::values())],
            'term_periods' => ['required', 'integer', 'min:1', 'max:600'],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'first_payment_date' => ['nullable', 'date_format:Y-m-d'],
            'custom_rule_config' => ['nullable', 'array'],
        ]);

        /** @var array<string, mixed>|null $customConfig */
        $customConfig = isset($v['custom_rule_config']) && is_array($v['custom_rule_config'])
            ? $v['custom_rule_config']
            : null;

        $terms = new LiabilityTermsDto(
            interestConvention: InterestConvention::from((string) $v['interest_convention']),
            principalOriginal: (string) $v['principal_original'],
            interestRate: (string) $v['interest_rate'],
            dayCountBasis: DayCountBasis::from((string) ($v['day_count_basis'] ?? DayCountBasis::ACT_365->value)),
            compoundingFrequency: CompoundingFrequency::from((string) ($v['compounding_frequency'] ?? CompoundingFrequency::MONTHLY->value)),
            ratePeriod: RatePeriod::from((string) ($v['rate_period'] ?? RatePeriod::ANNUAL->value)),
            paymentFrequency: PaymentFrequency::from((string) ($v['payment_frequency'] ?? PaymentFrequency::MONTHLY->value)),
            termPeriods: (int) $v['term_periods'],
            customRuleConfig: $customConfig,
        );

        $startDate = isset($v['start_date']) ? (string) $v['start_date'] : Carbon::today()->toDateString();
        $firstPaymentDate = isset($v['first_payment_date']) ? (string) $v['first_payment_date'] : null;

        $schedule = $this->scheduleService->buildSchedule($terms, $startDate, $firstPaymentDate);

        return ApiResponder::ok($schedule->toArray());
    }
}
