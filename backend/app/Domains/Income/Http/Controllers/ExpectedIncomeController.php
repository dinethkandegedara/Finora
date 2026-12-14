<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\DeductionType;
use App\Domains\Income\Enums\ExpectedIncomeStatus;
use App\Domains\Income\Http\Resources\ExpectedIncomeResource;
use App\Domains\Income\Http\Resources\IncomeRecordResource;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Services\ExpectedIncomeService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExpectedIncomeController
{
    public function __construct(
        private readonly ExpectedIncomeService $expectedIncomeService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = ExpectedIncome::query()
            ->withoutTenantScope()
            ->with(['incomeSource', 'incomeRecords'])
            ->where('user_id', $user->id)
            ->orderBy('expected_date')
            ->orderBy('id');

        $statusFilter = $request->query('status');
        if (is_string($statusFilter) && $statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === ExpectedIncomeStatus::OVERDUE->value) {
                $query->whereIn('status', [
                    ExpectedIncomeStatus::EXPECTED->value,
                    ExpectedIncomeStatus::PARTIALLY_RECEIVED->value,
                    ExpectedIncomeStatus::OVERDUE->value,
                ])->whereDate('expected_date', '<', Carbon::today()->toDateString());
            } else {
                $query->where('status', $statusFilter);
            }
        }

        if ($request->filled('income_source_id')) {
            $query->where('income_source_id', (int) $request->query('income_source_id'));
        }

        return ApiResponder::ok(ExpectedIncomeResource::collection($query->get())->resolve());
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'income_source_id' => ['required', 'integer', Rule::exists('income_sources', 'id')->where('user_id', $user->id)],
            'title' => ['required', 'string', 'max:160'],
            'expected_date' => ['required', 'date_format:Y-m-d'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'expected_gross_amount' => ['required', 'numeric', 'min:0.0001'],
            'expected_net_amount' => ['required', 'numeric', 'min:0'],
            'probability_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $gross = BigDecimal::of((string) $v['expected_gross_amount'])->toScale(4, RoundingMode::HalfEven);
        $net = BigDecimal::of((string) $v['expected_net_amount'])->toScale(4, RoundingMode::HalfEven);
        if ($net->isGreaterThan($gross)) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'Expected net amount cannot exceed expected gross amount.',
                422,
                ['expected_net_amount' => ['Expected net amount cannot exceed expected gross amount.']],
            );
        }

        $expected = ExpectedIncome::query()->create([
            'user_id' => $user->id,
            'income_source_id' => (int) $v['income_source_id'],
            'title' => (string) $v['title'],
            'expected_date' => (string) $v['expected_date'],
            'currency_code' => strtoupper((string) $v['currency_code']),
            'expected_gross_amount' => $gross->__toString(),
            'expected_net_amount' => $net->__toString(),
            'received_net_amount' => '0.0000',
            'probability_percent' => isset($v['probability_percent']) ? (int) $v['probability_percent'] : 100,
            'status' => ExpectedIncomeStatus::EXPECTED,
            'notes' => isset($v['notes']) ? (string) $v['notes'] : null,
        ]);

        $expected->load(['incomeSource', 'incomeRecords']);

        return ApiResponder::created((new ExpectedIncomeResource($expected))->resolve());
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ExpectedIncome|null $expected */
        $expected = ExpectedIncome::query()->withoutTenantScope()->find($id);
        if ($expected === null || Gate::denies('update', $expected)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Expected income not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'income_source_id' => ['sometimes', 'integer', Rule::exists('income_sources', 'id')->where('user_id', $user->id)],
            'title' => ['sometimes', 'string', 'max:160'],
            'expected_date' => ['sometimes', 'date_format:Y-m-d'],
            'expected_gross_amount' => ['sometimes', 'numeric', 'min:0.0001'],
            'expected_net_amount' => ['sometimes', 'numeric', 'min:0'],
            'probability_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in([ExpectedIncomeStatus::EXPECTED->value, ExpectedIncomeStatus::CANCELLED->value])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $nextGross = isset($v['expected_gross_amount'])
            ? BigDecimal::of((string) $v['expected_gross_amount'])->toScale(4, RoundingMode::HalfEven)
            : BigDecimal::of($expected->expected_gross_amount);
        $nextNet = isset($v['expected_net_amount'])
            ? BigDecimal::of((string) $v['expected_net_amount'])->toScale(4, RoundingMode::HalfEven)
            : BigDecimal::of($expected->expected_net_amount);

        if ($nextNet->isGreaterThan($nextGross)) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'Expected net amount cannot exceed expected gross amount.',
                422,
            );
        }

        $payload = [];
        foreach (['income_source_id', 'title', 'expected_date', 'probability_percent', 'status', 'notes'] as $field) {
            if (array_key_exists($field, $v)) {
                $payload[$field] = $v[$field];
            }
        }
        if (isset($v['expected_gross_amount'])) {
            $payload['expected_gross_amount'] = $nextGross->__toString();
        }
        if (isset($v['expected_net_amount'])) {
            $payload['expected_net_amount'] = $nextNet->__toString();
        }

        $expected->update($payload);
        $expected->refresh()->load(['incomeSource', 'incomeRecords']);

        return ApiResponder::ok((new ExpectedIncomeResource($expected))->resolve());
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var ExpectedIncome|null $expected */
        $expected = ExpectedIncome::query()->withoutTenantScope()->find($id);
        if ($expected === null || Gate::denies('delete', $expected)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Expected income not found.', 404);
        }

        $expected->delete();

        return ApiResponder::ok(['deleted' => true, 'id' => $id]);
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        /** @var ExpectedIncome|null $expected */
        $expected = ExpectedIncome::query()->withoutTenantScope()->find($id);
        if ($expected === null || Gate::denies('update', $expected)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Expected income not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::INCOME->value),
            ],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'gross_amount' => ['required', 'numeric', 'min:0.0001'],
            'fx_rate_override' => ['nullable', 'numeric', 'min:0.0000000001'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'deductions' => ['sometimes', 'array'],
            'deductions.*.deduction_type' => ['required', 'string', Rule::in(DeductionType::values())],
            'deductions.*.label' => ['required', 'string', 'max:100'],
            'deductions.*.amount' => ['required', 'numeric', 'min:0.0001'],
            'deductions.*.expense_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'deductions.*.destination_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
        ]);

        $res = $this->expectedIncomeService->receive($user, $expected, $v);

        return ApiResponder::created([
            'expected_income' => (new ExpectedIncomeResource($res['expected_income']))->resolve(),
            'income_record' => (new IncomeRecordResource($res['income_record']))->resolve(),
        ]);
    }

    public function matchRecord(Request $request, int $id): JsonResponse
    {
        /** @var ExpectedIncome|null $expected */
        $expected = ExpectedIncome::query()->withoutTenantScope()->find($id);
        if ($expected === null || Gate::denies('update', $expected)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Expected income not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'income_record_id' => ['required', 'integer', Rule::exists('income_records', 'id')->where('user_id', $user->id)],
        ]);

        $updated = $this->expectedIncomeService->matchExistingRecord($user, $expected, (int) $v['income_record_id']);

        return ApiResponder::ok((new ExpectedIncomeResource($updated))->resolve());
    }
}
