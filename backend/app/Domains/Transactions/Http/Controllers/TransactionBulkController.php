<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\DuplicateDetectionService;
use App\Domains\Transactions\Services\TransactionBulkActionService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class TransactionBulkController
{
    public function __construct(
        private readonly DuplicateDetectionService $duplicateService,
        private readonly TransactionBulkActionService $bulkService,
    ) {}

    public function checkDuplicates(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $types = array_map(fn (TransactionType $t): string => $t->value, TransactionType::cases());

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'transaction_type' => ['required', 'string', Rule::in($types)],
            'description' => ['nullable', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:160'],
        ]);

        $text = isset($v['payee']) && is_string($v['payee']) && trim($v['payee']) !== ''
            ? $v['payee']
            : (isset($v['description']) && is_string($v['description']) ? $v['description'] : '');

        return ApiResponder::ok($this->duplicateService->check(
            $user,
            (int) $v['financial_account_id'],
            (string) $v['transaction_date'],
            (string) $v['amount'],
            (string) $v['transaction_type'],
            $text,
        ));
    }

    public function bulk(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'action' => ['required', 'string', 'in:recategorize,add_tags,remove_tags,void,export_csv'],
            'transaction_ids' => ['required', 'array', 'min:1', 'max:200'],
            'transaction_ids.*' => ['integer', 'min:1'],
            'category_id' => ['required_if:action,recategorize', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'tag_ids' => ['required_if:action,add_tags,remove_tags', 'array'],
            'tag_ids.*' => ['integer', 'min:1'],
            'reason' => ['required_if:action,void', 'string', 'min:3', 'max:255'],
            'confirm_reconciled_override' => ['sometimes', 'boolean'],
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_map(intval(...), is_array($v['transaction_ids']) ? $v['transaction_ids'] : []));
        $action = (string) $v['action'];

        if ($action === 'export_csv') {
            $csv = $this->bulkService->buildCsvExport($user, $ids);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="finora-transactions-export.csv"',
            ]);
        }

        $affected = match ($action) {
            'recategorize' => $this->bulkService->recategorize($user, $ids, (int) $v['category_id']),
            'add_tags' => $this->bulkService->modifyTags($user, $ids, array_values(array_map(intval(...), is_array($v['tag_ids']) ? $v['tag_ids'] : [])), true),
            'remove_tags' => $this->bulkService->modifyTags($user, $ids, array_values(array_map(intval(...), is_array($v['tag_ids']) ? $v['tag_ids'] : [])), false),
            'void' => $this->bulkService->voidAll($user, $ids, (string) $v['reason'], (bool) ($v['confirm_reconciled_override'] ?? false)),
            default => 0,
        };

        return ApiResponder::ok(['action' => $action, 'affected_count' => $affected]);
    }
}
