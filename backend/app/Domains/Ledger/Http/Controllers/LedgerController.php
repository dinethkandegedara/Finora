<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Http\Resources\JournalEntryResource;
use App\Domains\Ledger\Models\JournalEntry;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LedgerController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));

        $query = JournalEntry::query()
            ->withoutTenantScope()
            ->with(['lines.ledgerAccount'])
            ->where('user_id', $user->id)
            ->orderByDesc('entry_date')
            ->orderByDesc('id');

        $sourceType = $request->query('source_type');
        if (is_string($sourceType) && trim($sourceType) !== '') {
            $query->where('source_type', trim($sourceType));
        }

        $status = $request->query('status');
        if (is_string($status) && in_array($status, ['posted', 'reversed'], true)) {
            $query->where('status', $status);
        }

        $from = $request->query('from');
        if (is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $query->where('entry_date', '>=', $from);
        }

        $to = $request->query('to');
        if (is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $query->where('entry_date', '<=', $to);
        }

        return ApiResponder::paginated($query->paginate($perPage), JournalEntryResource::class);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var JournalEntry|null $entry */
        $entry = JournalEntry::query()
            ->withoutTenantScope()
            ->with(['lines.ledgerAccount'])
            ->find($id);

        if ($entry === null || Gate::denies('view', $entry)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested journal entry was not found.',
                404,
            );
        }

        return ApiResponder::ok((new JournalEntryResource($entry))->resolve($request));
    }
}
