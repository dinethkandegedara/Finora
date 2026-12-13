<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Controllers;

use App\Domains\Accounts\Http\Requests\StoreFinancialAccountRequest;
use App\Domains\Accounts\Http\Requests\UpdateFinancialAccountRequest;
use App\Domains\Accounts\Http\Resources\FinancialAccountResource;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountHistoryService;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Accounts\Services\AccountSummaryService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FinancialAccountController
{
    public function __construct(
        private readonly AccountManagementService $accountService,
        private readonly AccountSummaryService $summaryService,
        private readonly AccountHistoryService $historyService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->summaryService->getSummary($user));
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('sort_order')
            ->orderBy('name');

        if (! $request->boolean('include_archived')) {
            $query->where('is_archived', false);
        }

        $type = $request->query('account_type');
        if (is_string($type) && trim($type) !== '') {
            $query->where('account_type', trim($type));
        }

        $currency = $request->query('currency_code');
        if (is_string($currency) && strlen(trim($currency)) === 3) {
            $query->where('currency_code', strtoupper(trim($currency)));
        }

        $accounts = $query->get();

        return ApiResponder::ok(
            FinancialAccountResource::collection($accounts)->resolve($request),
            ['count' => $accounts->count()],
        );
    }

    public function store(StoreFinancialAccountRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $account = $this->accountService->create($user, $request->validated());

        return ApiResponder::created((new FinancialAccountResource($account))->resolve($request));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('view', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        return ApiResponder::ok((new FinancialAccountResource($account))->resolve($request));
    }

    public function update(UpdateFinancialAccountRequest $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('update', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var User $user */
        $user = $request->user();
        $updated = $this->accountService->update($user, $account, $request->validated());

        return ApiResponder::ok((new FinancialAccountResource($updated))->resolve($request));
    }

    public function history(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('view', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'range' => ['sometimes', 'string', 'in:30d,90d,1y,custom'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->historyService->getHistory(
            $user,
            $account,
            isset($validated['range']) ? (string) $validated['range'] : '30d',
            isset($validated['from_date']) ? (string) $validated['from_date'] : null,
            isset($validated['to_date']) ? (string) $validated['to_date'] : null,
        ));
    }

    public function ledgerLines(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('view', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var User $user */
        $user = $request->user();
        $perPage = (int) $request->query('per_page', '25');
        $page = (int) $request->query('page', '1');

        $result = $this->historyService->getLedgerLines($user, $account, $perPage, $page);

        return ApiResponder::ok($result['items'], ['pagination' => $result['pagination']]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('update', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'force_archive_with_nonzero_balance' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $archived = $this->accountService->archive(
            $user,
            $account,
            (bool) ($validated['force_archive_with_nonzero_balance'] ?? false),
        );

        return ApiResponder::ok((new FinancialAccountResource($archived))->resolve($request));
    }

    public function unarchive(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('update', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var User $user */
        $user = $request->user();
        $restored = $this->accountService->unarchive($user, $account);

        return ApiResponder::ok((new FinancialAccountResource($restored))->resolve($request));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var FinancialAccount|null $account */
        $account = FinancialAccount::query()->withoutTenantScope()->find($id);

        if ($account === null || Gate::denies('delete', $account)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested financial account was not found.',
                404,
            );
        }

        /** @var User $user */
        $user = $request->user();
        $this->accountService->delete($user, $account);

        return ApiResponder::ok(['deleted' => true]);
    }
}
