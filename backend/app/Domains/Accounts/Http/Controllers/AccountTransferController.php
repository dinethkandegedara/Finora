<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Controllers;

use App\Domains\Accounts\DTOs\TransferDto;
use App\Domains\Accounts\Http\Requests\StoreAccountTransferRequest;
use App\Domains\Accounts\Http\Resources\FinancialAccountResource;
use App\Domains\Accounts\Services\AccountTransferService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Http\Resources\JournalEntryResource;
use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;

class AccountTransferController extends Controller
{
    public function __construct(
        private readonly AccountTransferService $transferService,
    ) {}

    public function store(StoreAccountTransferRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $result = $this->transferService->transfer($user, new TransferDto(
            fromAccountId: (int) $validated['from_account_id'],
            toAccountId: (int) $validated['to_account_id'],
            sourceAmount: (string) $validated['source_amount'],
            entryDate: (string) $validated['entry_date'],
            destinationAmount: isset($validated['destination_amount']) ? (string) $validated['destination_amount'] : null,
            fxRate: isset($validated['fx_rate']) ? (string) $validated['fx_rate'] : null,
            feeAmount: isset($validated['fee_amount']) ? (string) $validated['fee_amount'] : null,
            description: isset($validated['description']) ? (string) $validated['description'] : null,
            memo: isset($validated['memo']) ? (string) $validated['memo'] : null,
        ));

        return ApiResponder::created([
            'journal_entry' => (new JournalEntryResource($result['journal_entry']))->resolve($request),
            'from_account' => (new FinancialAccountResource($result['from_account']))->resolve($request),
            'to_account' => (new FinancialAccountResource($result['to_account']))->resolve($request),
        ]);
    }
}
