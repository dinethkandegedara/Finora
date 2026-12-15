<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Domains\Liabilities\Http\Requests\StoreLiabilityRequest;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilityPayment;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Services\AmortizationScheduleService;
use App\Domains\Liabilities\Services\LiabilityManagementService;
use App\Domains\Liabilities\Services\LiabilitySettlementService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LiabilityController
{
    public function __construct(
        private readonly AmortizationScheduleService $scheduleService,
        private readonly LiabilityManagementService $managementService,
        private readonly LiabilitySettlementService $settlementService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Liability::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('liability_type')) {
            $query->where('liability_type', (string) $request->query('liability_type'));
        }

        $items = $query->get()->map(fn (Liability $l): array => $this->serializeLiability($l))->values()->all();

        return ApiResponder::ok($items);
    }

    public function store(StoreLiabilityRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $liability = $this->managementService->create($user, $validated);

        return ApiResponder::created($this->serializeLiability($liability, true));
    }

    public function show(int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()
            ->withoutTenantScope()
            ->with([
                'schedules' => fn ($q) => $q->orderBy('installment_number'),
                'payments' => fn ($q) => $q->orderByDesc('payment_date')->orderByDesc('id'),
            ])
            ->find($id);

        if ($liability === null || Gate::denies('view', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        return ApiResponder::ok($this->serializeLiability($liability, true));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('update', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'lender_name' => ['nullable', 'string', 'max:140'],
            'account_reference' => ['nullable', 'string', 'max:80'],
            'prepayment_mode' => ['sometimes', 'string', Rule::in(PrepaymentMode::values())],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->managementService->update($user, $liability, $v);

        return ApiResponder::ok($this->serializeLiability($updated));
    }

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

    public function recordLateFee(Request $request, int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('update', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'fee_amount' => ['required', 'numeric', 'gt:0'],
            'liability_schedule_id' => ['nullable', 'integer', Rule::exists('liability_schedules', 'id')->where('user_id', $user->id)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->settlementService->recordLateFee(
            $user,
            $liability,
            (string) $v['fee_amount'],
            isset($v['liability_schedule_id']) ? (int) $v['liability_schedule_id'] : null,
            isset($v['notes']) ? (string) $v['notes'] : null,
        );

        return ApiResponder::ok($this->serializeLiability($updated, true));
    }

    public function settlementQuote(Request $request, int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('view', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'settlement_date' => ['sometimes', 'date_format:Y-m-d'],
            'early_termination_fee' => ['sometimes', 'numeric', 'min:0'],
            'interest_rebate' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $quote = $this->settlementService->quoteEarlySettlement(
            $liability,
            isset($v['settlement_date']) ? (string) $v['settlement_date'] : Carbon::today()->toDateString(),
            isset($v['early_termination_fee']) ? (string) $v['early_termination_fee'] : '0.0000',
            isset($v['interest_rebate']) ? (string) $v['interest_rebate'] : '0.0000',
        );

        return ApiResponder::ok($quote);
    }

    public function settle(Request $request, int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('update', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'early_termination_fee' => ['sometimes', 'numeric', 'min:0'],
            'interest_rebate' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->settlementService->settleEarly(
            $user,
            $liability,
            (int) $v['financial_account_id'],
            (string) $v['settlement_date'],
            isset($v['early_termination_fee']) ? (string) $v['early_termination_fee'] : '0.0000',
            isset($v['interest_rebate']) ? (string) $v['interest_rebate'] : '0.0000',
            isset($v['notes']) ? (string) $v['notes'] : null,
        );

        return ApiResponder::ok($result);
    }

    /** @return array<string, mixed> */
    private function serializeLiability(Liability $l, bool $withDetails = false): array
    {
        $base = [
            'id' => $l->id,
            'ledger_account_id' => $l->ledger_account_id,
            'name' => $l->name,
            'liability_type' => $l->liability_type->value,
            'lender_name' => $l->lender_name,
            'account_reference' => $l->account_reference,
            'currency_code' => $l->currency_code,
            'principal_original' => $l->principal_original,
            'principal_outstanding' => $l->principal_outstanding,
            'accrued_interest_unpaid' => $l->accrued_interest_unpaid,
            'unpaid_fees' => $l->unpaid_fees,
            'interest_convention' => $l->interest_convention->value,
            'day_count_basis' => $l->day_count_basis->value,
            'compounding_frequency' => $l->compounding_frequency->value,
            'interest_rate' => $l->interest_rate,
            'rate_period' => $l->rate_period->value,
            'payment_frequency' => $l->payment_frequency->value,
            'term_periods' => $l->term_periods,
            'start_date' => $l->start_date->toDateString(),
            'first_payment_date' => $l->first_payment_date?->toDateString(),
            'maturity_date' => $l->maturity_date?->toDateString(),
            'last_accrual_date' => $l->last_accrual_date->toDateString(),
            'prepayment_mode' => $l->prepayment_mode->value,
            'custom_rule_config' => $l->custom_rule_config,
            'status' => $l->status->value,
            'notes' => $l->notes,
        ];

        if ($withDetails) {
            $base['schedules'] = $l->schedules->map(static fn (LiabilitySchedule $s): array => [
                'id' => $s->id,
                'installment_number' => $s->installment_number,
                'due_date' => $s->due_date->toDateString(),
                'opening_principal' => $s->opening_principal,
                'scheduled_principal' => $s->scheduled_principal,
                'scheduled_interest' => $s->scheduled_interest,
                'scheduled_fees' => $s->scheduled_fees,
                'scheduled_total' => $s->scheduled_total,
                'closing_principal' => $s->closing_principal,
                'paid_amount' => $s->paid_amount,
                'status' => $s->status->value,
            ])->values()->all();

            $base['payments'] = $l->payments->map(static fn (LiabilityPayment $p): array => [
                'id' => $p->id,
                'transaction_id' => $p->transaction_id,
                'liability_schedule_id' => $p->liability_schedule_id,
                'payment_date' => $p->payment_date->toDateString(),
                'payment_type' => $p->payment_type->value,
                'total_paid' => $p->total_paid,
                'principal_component' => $p->principal_component,
                'interest_component' => $p->interest_component,
                'fee_component' => $p->fee_component,
                'notes' => $p->notes,
            ])->values()->all();
        }

        return $base;
    }
}
