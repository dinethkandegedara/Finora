<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Controllers;

use App\Domains\Accounts\Http\Resources\AccountReconciliationResource;
use App\Domains\Accounts\Models\AccountReconciliation;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountReconciliationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountReconciliationController extends Controller
{
    public function __construct(
        private readonly AccountReconciliationService $reconciliationService,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('view', $account);

        $reconciliations = AccountReconciliation::query()
            ->where('financial_account_id', $account->id)
            ->orderByDesc('statement_date')
            ->orderByDesc('id')
            ->get();

        return ApiResponder::ok(
            AccountReconciliationResource::collection($reconciliations)->resolve($request),
        );
    }

    public function store(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('update', $account);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'statement_date' => ['required', 'date_format:Y-m-d'],
            'statement_balance' => ['required', 'string', 'regex:/^-?\d{1,15}(\.\d{1,4})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reconciliation = $this->reconciliationService->start(
            $user,
            $account,
            (string) $validated['statement_date'],
            (string) $validated['statement_balance'],
            isset($validated['notes']) ? (string) $validated['notes'] : null,
        );

        return ApiResponder::created([
            'reconciliation' => (new AccountReconciliationResource($reconciliation))->resolve($request),
            'lines' => $this->reconciliationService->getWorkbenchLines($user, $account, $reconciliation),
        ]);
    }

    public function show(Request $request, int $id, int $recId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('view', $account);

        $reconciliation = AccountReconciliation::query()
            ->where('financial_account_id', $account->id)
            ->findOrFail($recId);

        return ApiResponder::ok([
            'reconciliation' => (new AccountReconciliationResource($reconciliation))->resolve($request),
            'lines' => $this->reconciliationService->getWorkbenchLines($user, $account, $reconciliation),
        ]);
    }

    public function updateItems(Request $request, int $id, int $recId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('update', $account);

        $reconciliation = AccountReconciliation::query()
            ->where('financial_account_id', $account->id)
            ->findOrFail($recId);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'clear_line_ids' => ['sometimes', 'array'],
            'clear_line_ids.*' => ['integer', 'min:1'],
            'unclear_line_ids' => ['sometimes', 'array'],
            'unclear_line_ids.*' => ['integer', 'min:1'],
        ]);

        /** @var list<int> $clearIds */
        $clearIds = array_map(intval(...), is_array($validated['clear_line_ids'] ?? null) ? $validated['clear_line_ids'] : []);
        /** @var list<int> $unclearIds */
        $unclearIds = array_map(intval(...), is_array($validated['unclear_line_ids'] ?? null) ? $validated['unclear_line_ids'] : []);

        $updated = $this->reconciliationService->toggleClearedItems($user, $reconciliation, $clearIds, $unclearIds);

        return ApiResponder::ok([
            'reconciliation' => (new AccountReconciliationResource($updated))->resolve($request),
            'lines' => $this->reconciliationService->getWorkbenchLines($user, $account, $updated),
        ]);
    }

    public function finalize(Request $request, int $id, int $recId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('update', $account);

        $reconciliation = AccountReconciliation::query()
            ->where('financial_account_id', $account->id)
            ->findOrFail($recId);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'post_adjustment_if_needed' => ['sometimes', 'boolean'],
        ]);

        $completed = $this->reconciliationService->finalize(
            $user,
            $reconciliation,
            (bool) ($validated['post_adjustment_if_needed'] ?? false),
        );

        return ApiResponder::ok(
            (new AccountReconciliationResource($completed))->resolve($request),
        );
    }

    public function cancel(Request $request, int $id, int $recId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = FinancialAccount::query()->findOrFail($id);
        Gate::authorize('update', $account);

        $reconciliation = AccountReconciliation::query()
            ->where('financial_account_id', $account->id)
            ->findOrFail($recId);

        $cancelled = $this->reconciliationService->cancel($user, $reconciliation);

        return ApiResponder::ok(
            (new AccountReconciliationResource($cancelled))->resolve($request),
        );
    }
}
