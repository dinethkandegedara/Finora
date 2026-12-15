<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Http\Requests\StoreLiabilityPaymentRequest;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilityPayment;
use App\Domains\Liabilities\Services\LiabilityManagementService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LiabilityPaymentController
{
    public function __construct(
        private readonly LiabilityManagementService $service,
    ) {}

    public function store(StoreLiabilityPaymentRequest $request, int $id): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('update', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $payment = $this->service->recordRepayment($user, $liability, $validated);

        return ApiResponder::created([
            'id' => $payment->id,
            'liability_id' => $payment->liability_id,
            'transaction_id' => $payment->transaction_id,
            'liability_schedule_id' => $payment->liability_schedule_id,
            'payment_date' => $payment->payment_date->toDateString(),
            'payment_type' => $payment->payment_type->value,
            'total_paid' => $payment->total_paid,
            'principal_component' => $payment->principal_component,
            'interest_component' => $payment->interest_component,
            'fee_component' => $payment->fee_component,
            'notes' => $payment->notes,
        ]);
    }

    public function void(Request $request, int $id, int $paymentId): JsonResponse
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->find($id);
        if ($liability === null || Gate::denies('update', $liability)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        /** @var LiabilityPayment|null $payment */
        $payment = LiabilityPayment::query()->withoutTenantScope()->where('liability_id', $liability->id)->find($paymentId);
        if ($payment === null) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Repayment not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'reason' => ['sometimes', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->service->voidRepayment($user, $liability, $payment, (string) ($v['reason'] ?? 'Repayment voided by user'));

        return ApiResponder::ok([
            'id' => $updated->id,
            'principal_outstanding' => $updated->principal_outstanding,
            'accrued_interest_unpaid' => $updated->accrued_interest_unpaid,
            'unpaid_fees' => $updated->unpaid_fees,
            'status' => $updated->status->value,
        ]);
    }
}
