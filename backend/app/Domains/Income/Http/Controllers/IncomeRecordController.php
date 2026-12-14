<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Income\DTOs\IncomeDeductionDto;
use App\Domains\Income\DTOs\RecordIncomeDto;
use App\Domains\Income\Enums\DeductionType;
use App\Domains\Income\Http\Requests\StoreIncomeRecordRequest;
use App\Domains\Income\Http\Resources\IncomeRecordResource;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Income\Services\IncomePostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IncomeRecordController
{
    public function __construct(
        private readonly IncomePostingService $postingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = IncomeRecord::query()
            ->withoutTenantScope()
            ->with(['incomeSource', 'transaction.financialAccount', 'deductions'])
            ->where('user_id', $user->id)
            ->orderByDesc('received_date')
            ->orderByDesc('id');

        if ($request->filled('income_source_id')) {
            $query->where('income_source_id', (int) $request->query('income_source_id'));
        }
        if (is_string($request->query('date_from')) && $request->query('date_from') !== '') {
            $query->whereDate('received_date', '>=', $request->query('date_from'));
        }
        if (is_string($request->query('date_to')) && $request->query('date_to') !== '') {
            $query->whereDate('received_date', '<=', $request->query('date_to'));
        }
        if ($request->boolean('unmatched_only', false)) {
            $query->whereNull('expected_income_id');
        }

        $perPage = min(max((int) $request->query('per_page', '50'), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponder::ok(
            IncomeRecordResource::collection($paginator->items())->resolve(),
            [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
        );
    }

    public function store(StoreIncomeRecordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validated();

        $deductions = [];
        if (isset($v['deductions']) && is_array($v['deductions'])) {
            foreach ($v['deductions'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $deductions[] = new IncomeDeductionDto(
                    deductionType: DeductionType::from((string) $row['deduction_type']),
                    label: (string) $row['label'],
                    amount: (string) $row['amount'],
                    expenseCategoryId: isset($row['expense_category_id']) ? (int) $row['expense_category_id'] : null,
                    destinationAccountId: isset($row['destination_account_id']) ? (int) $row['destination_account_id'] : null,
                );
            }
        }

        /** @var list<int> $tagIds */
        $tagIds = isset($v['tag_ids']) && is_array($v['tag_ids'])
            ? array_values(array_map(intval(...), $v['tag_ids']))
            : [];

        $record = $this->postingService->record($user, new RecordIncomeDto(
            incomeSourceId: (int) $v['income_source_id'],
            financialAccountId: (int) $v['financial_account_id'],
            receivedDate: (string) $v['received_date'],
            grossAmount: (string) $v['gross_amount'],
            categoryId: isset($v['category_id']) ? (int) $v['category_id'] : null,
            payPeriodStart: isset($v['pay_period_start']) ? (string) $v['pay_period_start'] : null,
            payPeriodEnd: isset($v['pay_period_end']) ? (string) $v['pay_period_end'] : null,
            fxRateOverride: isset($v['fx_rate_override']) ? (string) $v['fx_rate_override'] : null,
            referenceNumber: isset($v['reference_number']) ? (string) $v['reference_number'] : null,
            notes: isset($v['notes']) ? (string) $v['notes'] : null,
            expectedIncomeId: null,
            deductions: $deductions,
            tagIds: $tagIds,
        ));

        return ApiResponder::created((new IncomeRecordResource($record))->resolve());
    }

    public function show(int $id): JsonResponse
    {
        /** @var IncomeRecord|null $record */
        $record = IncomeRecord::query()
            ->withoutTenantScope()
            ->with(['incomeSource', 'transaction.financialAccount', 'deductions'])
            ->find($id);

        if ($record === null || Gate::denies('view', $record)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Income record not found.', 404);
        }

        return ApiResponder::ok((new IncomeRecordResource($record))->resolve());
    }

    public function void(Request $request, int $id): JsonResponse
    {
        /** @var IncomeRecord|null $record */
        $record = IncomeRecord::query()->withoutTenantScope()->find($id);
        if ($record === null || Gate::denies('update', $record)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Income record not found.', 404);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $voided = $this->postingService->void(
            $user,
            $record,
            isset($validated['reason']) && is_string($validated['reason']) ? $validated['reason'] : null,
        );

        return ApiResponder::ok((new IncomeRecordResource($voided))->resolve());
    }
}
