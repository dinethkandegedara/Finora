<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Controllers;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\ImportBatch;
use App\Domains\Transactions\Services\CsvTransactionImportService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TransactionImportController
{
    public function __construct(
        private readonly CsvTransactionImportService $importService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $batches = ImportBatch::query()
            ->withoutTenantScope()
            ->with('financialAccount')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $payload = [];
        foreach ($batches as $b) {
            $payload[] = $this->serializeBatch($b);
        }

        return ApiResponder::ok($payload);
    }

    public function show(int $id): JsonResponse
    {
        /** @var ImportBatch|null $batch */
        $batch = ImportBatch::query()
            ->withoutTenantScope()
            ->with(['financialAccount', 'rows'])
            ->find($id);

        if ($batch === null || Gate::denies('view', $batch)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Import batch not found.', 404);
        }

        return ApiResponder::ok([
            'batch' => $this->serializeBatch($batch),
            'rows' => $batch->rows->map(fn ($r): array => [
                'id' => $r->id,
                'row_number' => $r->row_number,
                'raw_data' => $r->raw_data_json,
                'normalized' => $r->normalized_json,
                'status' => $r->status,
                'errors' => $r->error_messages_json ?? [],
                'matched_transaction_id' => $r->matched_transaction_id,
                'created_transaction_id' => $r->created_transaction_id,
            ])->values()->all(),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        /** @var FinancialAccount $account */
        $account = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail((int) $request->input('financial_account_id'));

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $res = $this->importService->upload($user, $account, $file);

        return ApiResponder::created([
            'batch' => $this->serializeBatch($res['batch']->load('financialAccount')),
            'headers' => $res['headers'],
            'sample_rows' => $res['sample_rows'],
            'delimiter' => $res['delimiter'],
        ]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        /** @var ImportBatch|null $batch */
        $batch = ImportBatch::query()->withoutTenantScope()->find($id);
        if ($batch === null || Gate::denies('update', $batch)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Import batch not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.date' => ['required', 'string'],
            'mapping.description' => ['required', 'string'],
            'mapping.amount_mode' => ['sometimes', 'string', 'in:signed,split_columns'],
            'mapping.amount' => ['nullable', 'string'],
            'mapping.debit' => ['nullable', 'string'],
            'mapping.credit' => ['nullable', 'string'],
            'mapping.payee' => ['nullable', 'string'],
            'mapping.reference' => ['nullable', 'string'],
            'options' => ['sometimes', 'array'],
            'options.date_format' => ['sometimes', 'string', 'in:auto,Y-m-d,d/m/Y,m/d/Y,Y/m/d,d-m-Y'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $mapping */
        $mapping = is_array($v['mapping']) ? $v['mapping'] : [];
        /** @var array<string, mixed> $options */
        $options = isset($v['options']) && is_array($v['options']) ? $v['options'] : [];

        $previewed = $this->importService->preview($user, $batch, $mapping, $options);

        return ApiResponder::ok([
            'batch' => $this->serializeBatch($previewed->load('financialAccount')),
            'rows' => $previewed->rows->map(fn ($r): array => [
                'id' => $r->id,
                'row_number' => $r->row_number,
                'raw_data' => $r->raw_data_json,
                'normalized' => $r->normalized_json,
                'status' => $r->status,
                'errors' => $r->error_messages_json ?? [],
                'matched_transaction_id' => $r->matched_transaction_id,
            ])->values()->all(),
        ]);
    }

    public function commit(Request $request, int $id): JsonResponse
    {
        /** @var ImportBatch|null $batch */
        $batch = ImportBatch::query()->withoutTenantScope()->find($id);
        if ($batch === null || Gate::denies('update', $batch)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Import batch not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'include_duplicate_row_ids' => ['sometimes', 'array'],
            'include_duplicate_row_ids.*' => ['integer', 'min:1'],
            'default_expense_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'default_income_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
        ]);

        /** @var list<int> $dupIds */
        $dupIds = isset($v['include_duplicate_row_ids']) && is_array($v['include_duplicate_row_ids'])
            ? array_values(array_map(intval(...), $v['include_duplicate_row_ids']))
            : [];

        $res = $this->importService->commit(
            $user,
            $batch,
            $dupIds,
            isset($v['default_expense_category_id']) ? (int) $v['default_expense_category_id'] : null,
            isset($v['default_income_category_id']) ? (int) $v['default_income_category_id'] : null,
        );

        $statusCode = $res['queued'] ? 202 : 200;

        return ApiResponder::ok([
            'queued' => $res['queued'],
            'batch' => $this->serializeBatch($res['batch']->load('financialAccount')),
        ], [], $statusCode);
    }

    public function rollback(Request $request, int $id): JsonResponse
    {
        /** @var ImportBatch|null $batch */
        $batch = ImportBatch::query()->withoutTenantScope()->find($id);
        if ($batch === null || Gate::denies('update', $batch)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Import batch not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $rolledBack = $this->importService->rollback($user, $batch);

        return ApiResponder::ok($this->serializeBatch($rolledBack->load('financialAccount')));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBatch(ImportBatch $b): array
    {
        return [
            'id' => $b->id,
            'financial_account_id' => $b->financial_account_id,
            'financial_account_name' => $b->relationLoaded('financialAccount') ? $b->financialAccount->name : null,
            'original_filename' => $b->original_filename,
            'status' => $b->status,
            'total_rows' => $b->total_rows,
            'valid_rows' => $b->valid_rows,
            'duplicate_rows' => $b->duplicate_rows,
            'error_rows' => $b->error_rows,
            'imported_rows' => $b->imported_rows,
            'created_at' => $b->created_at->toIso8601String(),
        ];
    }
}
