<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\ReceivableInterestConvention;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Services\DebtReceivableService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DebtReceivableController
{
    public function __construct(
        private readonly DebtReceivableService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $status = $request->filled('status') ? (string) $request->query('status') : null;

        return ApiResponder::ok($this->service->summaryAndList($user, $status));
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'counterparty_name' => ['required', 'string', 'max:140'],
            'counterparty_contact' => ['nullable', 'string', 'max:160'],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'principal_lent' => ['required', 'numeric', 'gt:0'],
            'interest_rate' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'interest_convention' => ['sometimes', 'string', Rule::in(ReceivableInterestConvention::values())],
            'lent_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'is_existing_receivable' => ['sometimes', 'boolean'],
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $receivable = $this->service->create($user, $v);

        return ApiResponder::created($this->service->serialize($receivable));
    }

    public function recordRepayment(Request $request, int $id): JsonResponse
    {
        /** @var DebtReceivable|null $receivable */
        $receivable = DebtReceivable::query()->withoutTenantScope()->find($id);
        if ($receivable === null || Gate::denies('update', $receivable)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Debt receivable not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'principal_received' => ['required', 'numeric', 'min:0'],
            'interest_received' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $updated = $this->service->recordRepayment($user, $receivable, $v);

        return ApiResponder::ok($this->service->serialize($updated));
    }

    public function writeOff(Request $request, int $id): JsonResponse
    {
        /** @var DebtReceivable|null $receivable */
        $receivable = DebtReceivable::query()->withoutTenantScope()->find($id);
        if ($receivable === null || Gate::denies('update', $receivable)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Debt receivable not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'write_off_date' => ['sometimes', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->service->writeOff(
            $user,
            $receivable,
            isset($v['write_off_date']) ? (string) $v['write_off_date'] : Carbon::today()->toDateString(),
            isset($v['reason']) ? (string) $v['reason'] : null,
        );

        return ApiResponder::ok($this->service->serialize($updated));
    }
}
