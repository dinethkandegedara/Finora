<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\DTOs\CategorizationCandidateDto;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Services\CategorizationRuleMatcherService;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Jobs\ProcessTransactionImportBatchJob;
use App\Domains\Transactions\Models\ImportBatch;
use App\Domains\Transactions\Models\ImportRow;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Csv\Reader;

class CsvTransactionImportService
{
    public const SYNC_ROW_LIMIT = 250;

    public function __construct(
        private readonly TransactionPostingService $postingService,
        private readonly TransactionMutationService $mutationService,
        private readonly DuplicateDetectionService $duplicateService,
        private readonly CategorizationRuleMatcherService $ruleMatcher,
    ) {}

    /**
     * @return array{batch: ImportBatch, headers: list<string>, sample_rows: list<array<string, string>>, delimiter: string}
     */
    public function upload(User $user, FinancialAccount $account, UploadedFile $file): array
    {
        if ($account->is_archived) {
            throw new FinoraDomainException(ErrorCode::ACCOUNT_ARCHIVED, 'Cannot import transactions into an archived account.', 422);
        }

        $uuidName = Str::uuid()->toString().'.csv';
        $relativePath = "imports/{$user->id}/{$uuidName}";
        $contents = (string) file_get_contents($file->getRealPath() ?: '');

        // Strip UTF-8 BOM if present
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        Storage::disk('private')->put($relativePath, $contents);

        $delimiter = $this->detectDelimiter($contents);
        $csv = Reader::createFromString($contents);
        $csv->setDelimiter($delimiter);
        $csv->setHeaderOffset(0);

        /** @var list<string> $headers */
        $headers = array_values(array_map(static fn ($h): string => trim((string) $h), $csv->getHeader()));

        $sampleRows = [];
        $count = 0;
        foreach ($csv->getRecords() as $record) {
            $count++;
            if (count($sampleRows) < 5) {
                $clean = [];
                foreach ($record as $k => $v) {
                    $clean[trim((string) $k)] = trim((string) $v);
                }
                $sampleRows[] = $clean;
            }
        }

        $batch = ImportBatch::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'financial_account_id' => $account->id,
            'original_filename' => $file->getClientOriginalName(),
            'storage_path' => $relativePath,
            'status' => 'uploaded',
            'options_json' => ['delimiter' => $delimiter],
            'total_rows' => $count,
        ]);

        return [
            'batch' => $batch,
            'headers' => $headers,
            'sample_rows' => $sampleRows,
            'delimiter' => $delimiter,
        ];
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @param  array<string, mixed>  $options
     */
    public function preview(User $user, ImportBatch $batch, array $mapping, array $options = []): ImportBatch
    {
        if (! Storage::disk('private')->exists($batch->storage_path)) {
            throw new FinoraDomainException(ErrorCode::NOT_FOUND, 'Uploaded CSV file could not be found.', 404);
        }

        $contents = (string) Storage::disk('private')->get($batch->storage_path);
        $delimiter = is_string($options['delimiter'] ?? null)
            ? $options['delimiter']
            : (is_string($batch->options_json['delimiter'] ?? null) ? (string) $batch->options_json['delimiter'] : ',');
        $dateFormat = is_string($options['date_format'] ?? null) ? $options['date_format'] : 'auto';
        $amountMode = is_string($mapping['amount_mode'] ?? null) ? $mapping['amount_mode'] : 'signed';

        $csv = Reader::createFromString($contents);
        $csv->setDelimiter($delimiter);
        $csv->setHeaderOffset(0);

        $dateCol = (string) ($mapping['date'] ?? '');
        $descCol = (string) ($mapping['description'] ?? '');
        $payeeCol = is_string($mapping['payee'] ?? null) ? $mapping['payee'] : null;
        $refCol = is_string($mapping['reference'] ?? null) ? $mapping['reference'] : null;
        $amountCol = is_string($mapping['amount'] ?? null) ? $mapping['amount'] : null;
        $debitCol = is_string($mapping['debit'] ?? null) ? $mapping['debit'] : null;
        $creditCol = is_string($mapping['credit'] ?? null) ? $mapping['credit'] : null;

        return DB::transaction(function () use (
            $user,
            $batch,
            $mapping,
            $options,
            $csv,
            $dateFormat,
            $amountMode,
            $dateCol,
            $descCol,
            $payeeCol,
            $refCol,
            $amountCol,
            $debitCol,
            $creditCol,
        ): ImportBatch {
            ImportRow::query()->withoutTenantScope()->where('import_batch_id', $batch->id)->delete();

            $rowNumber = 0;
            $validCount = 0;
            $dupCount = 0;
            $errorCount = 0;

            foreach ($csv->getRecords() as $rawRecord) {
                $rowNumber++;
                $clean = [];
                foreach ($rawRecord as $k => $v) {
                    $clean[trim((string) $k)] = trim((string) $v);
                }

                $errors = [];

                $rawDate = $clean[$dateCol] ?? '';
                $parsedDate = $this->parseDate($rawDate, $dateFormat);
                if ($parsedDate === null) {
                    $errors[] = "Invalid date value: '{$rawDate}'.";
                }

                $description = $clean[$descCol] ?? '';
                if ($description === '') {
                    $errors[] = 'Description is required.';
                }

                $txType = null;
                $absAmount = null;

                if ($amountMode === 'split_columns') {
                    $rawDebit = $this->cleanNumericString($clean[$debitCol ?? ''] ?? '');
                    $rawCredit = $this->cleanNumericString($clean[$creditCol ?? ''] ?? '');
                    $debitDec = $this->tryParseDecimal($rawDebit);
                    $creditDec = $this->tryParseDecimal($rawCredit);

                    if ($debitDec !== null && $debitDec->isPositive() && ($creditDec === null || $creditDec->isZero())) {
                        $txType = TransactionType::EXPENSE->value;
                        $absAmount = (string) $debitDec->toScale(4, RoundingMode::HalfUp);
                    } elseif ($creditDec !== null && $creditDec->isPositive() && ($debitDec === null || $debitDec->isZero())) {
                        $txType = TransactionType::INCOME->value;
                        $absAmount = (string) $creditDec->toScale(4, RoundingMode::HalfUp);
                    } else {
                        $errors[] = 'Exactly one positive Debit or Credit amount is required.';
                    }
                } else {
                    $rawAmt = $this->cleanNumericString($clean[$amountCol ?? ''] ?? '');
                    $amtDec = $this->tryParseDecimal($rawAmt);
                    if ($amtDec === null || $amtDec->isZero()) {
                        $errors[] = "Invalid or zero amount: '{$rawAmt}'.";
                    } else {
                        $txType = $amtDec->isNegative() ? TransactionType::EXPENSE->value : TransactionType::INCOME->value;
                        $absAmount = (string) $amtDec->abs()->toScale(4, RoundingMode::HalfUp);
                    }
                }

                $payee = $payeeCol !== null && ($clean[$payeeCol] ?? '') !== '' ? $clean[$payeeCol] : null;
                $ref = $refCol !== null && ($clean[$refCol] ?? '') !== '' ? $clean[$refCol] : null;

                if ($errors !== []) {
                    $errorCount++;
                    ImportRow::query()->withoutTenantScope()->create([
                        'user_id' => $user->id,
                        'import_batch_id' => $batch->id,
                        'row_number' => $rowNumber,
                        'raw_data_json' => $clean,
                        'normalized_json' => null,
                        'status' => 'error',
                        'error_messages_json' => $errors,
                    ]);

                    continue;
                }

                // Auto-categorization rule matching
                $ruleMatch = $this->ruleMatcher->match(
                    $user,
                    new CategorizationCandidateDto(
                        description: $description,
                        payee: $payee,
                        amount: $absAmount,
                        financialAccountId: $batch->financial_account_id,
                        transactionType: $txType,
                    ),
                    recordHits: false,
                );

                // Duplicate detection
                $dupCheck = $this->duplicateService->check(
                    $user,
                    $batch->financial_account_id,
                    (string) $parsedDate,
                    (string) $absAmount,
                    (string) $txType,
                    $payee ?? $description,
                );

                $isDup = $dupCheck['has_probable_match'];
                $matchedId = $isDup ? (int) $dupCheck['matches'][0]['id'] : null;

                if ($isDup) {
                    $dupCount++;
                } else {
                    $validCount++;
                }

                ImportRow::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'import_batch_id' => $batch->id,
                    'row_number' => $rowNumber,
                    'raw_data_json' => $clean,
                    'normalized_json' => [
                        'transaction_date' => $parsedDate,
                        'transaction_type' => $txType,
                        'amount' => $absAmount,
                        'description' => $description,
                        'payee' => $payee,
                        'reference_number' => $ref,
                        'suggested_category_id' => $ruleMatch?->assignCategoryId,
                        'suggested_tag_ids' => $ruleMatch !== null ? $ruleMatch->assignTagIds : [],
                    ],
                    'status' => $isDup ? 'duplicate' : 'valid',
                    'matched_transaction_id' => $matchedId,
                ]);
            }

            $batch->forceFill([
                'status' => 'previewed',
                'column_mapping_json' => $mapping,
                'options_json' => array_merge($batch->options_json ?? [], $options),
                'total_rows' => $rowNumber,
                'valid_rows' => $validCount,
                'duplicate_rows' => $dupCount,
                'error_rows' => $errorCount,
            ])->save();

            return $batch->refresh()->load('rows');
        });
    }

    /**
     * @param  list<int>  $includeDuplicateRowIds
     * @return array{queued: bool, batch: ImportBatch}
     */
    public function commit(
        User $user,
        ImportBatch $batch,
        array $includeDuplicateRowIds = [],
        ?int $defaultExpenseCategoryId = null,
        ?int $defaultIncomeCategoryId = null,
    ): array {
        if ($batch->status !== 'previewed') {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Import batch must be previewed before committing.', 422);
        }

        $targetCount = $batch->valid_rows + count($includeDuplicateRowIds);
        if ($targetCount > self::SYNC_ROW_LIMIT) {
            $batch->forceFill(['status' => 'processing'])->save();
            ProcessTransactionImportBatchJob::dispatch(
                $user->id,
                $batch->id,
                $includeDuplicateRowIds,
                $defaultExpenseCategoryId,
                $defaultIncomeCategoryId,
            );

            return ['queued' => true, 'batch' => $batch->refresh()];
        }

        $completed = $this->executeCommit(
            $user,
            $batch,
            $includeDuplicateRowIds,
            $defaultExpenseCategoryId,
            $defaultIncomeCategoryId,
        );

        return ['queued' => false, 'batch' => $completed];
    }

    /**
     * @param  list<int>  $includeDuplicateRowIds
     */
    public function executeCommit(
        User $user,
        ImportBatch $batch,
        array $includeDuplicateRowIds = [],
        ?int $defaultExpenseCategoryId = null,
        ?int $defaultIncomeCategoryId = null,
    ): ImportBatch {
        $fallbackExpense = $defaultExpenseCategoryId ?? $this->resolveFallbackCategoryId($user, CategoryDomainType::EXPENSE);
        $fallbackIncome = $defaultIncomeCategoryId ?? $this->resolveFallbackCategoryId($user, CategoryDomainType::INCOME);

        $rows = ImportRow::query()
            ->withoutTenantScope()
            ->where('import_batch_id', $batch->id)
            ->where(function ($q) use ($includeDuplicateRowIds): void {
                $q->where('status', 'valid');
                if ($includeDuplicateRowIds !== []) {
                    $q->orWhere(function ($sub) use ($includeDuplicateRowIds): void {
                        $sub->where('status', 'duplicate')->whereIn('id', $includeDuplicateRowIds);
                    });
                }
            })
            ->orderBy('row_number')
            ->get();

        $importedCount = 0;

        foreach ($rows as $row) {
            $norm = $row->normalized_json;
            if (! is_array($norm)) {
                continue;
            }

            $txType = TransactionType::from((string) $norm['transaction_type']);
            $catId = isset($norm['suggested_category_id']) && is_numeric($norm['suggested_category_id'])
                ? (int) $norm['suggested_category_id']
                : ($txType === TransactionType::INCOME ? $fallbackIncome : $fallbackExpense);

            $tagIds = isset($norm['suggested_tag_ids']) && is_array($norm['suggested_tag_ids'])
                ? array_values(array_map(intval(...), $norm['suggested_tag_ids']))
                : [];

            $txn = $this->postingService->create($user, new CreateTransactionDto(
                transactionType: $txType,
                financialAccountId: $batch->financial_account_id,
                transactionDate: (string) $norm['transaction_date'],
                amount: (string) $norm['amount'],
                description: (string) $norm['description'],
                categoryId: $catId,
                payee: isset($norm['payee']) && is_string($norm['payee']) ? $norm['payee'] : null,
                referenceNumber: isset($norm['reference_number']) && is_string($norm['reference_number']) ? $norm['reference_number'] : null,
                tagIds: $tagIds,
                importBatchId: $batch->id,
            ));

            $row->forceFill([
                'status' => 'imported',
                'created_transaction_id' => $txn->id,
            ])->save();
            $importedCount++;
        }

        // Mark unimported duplicate rows as skipped
        ImportRow::query()
            ->withoutTenantScope()
            ->where('import_batch_id', $batch->id)
            ->where('status', 'duplicate')
            ->update(['status' => 'skipped']);

        $batch->forceFill([
            'status' => 'completed',
            'imported_rows' => $importedCount,
        ])->save();

        return $batch->refresh();
    }

    public function rollback(User $user, ImportBatch $batch): ImportBatch
    {
        if ($batch->status !== 'completed') {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Only completed import batches can be rolled back.', 422);
        }

        return DB::transaction(function () use ($user, $batch): ImportBatch {
            $txns = Transaction::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('import_batch_id', $batch->id)
                ->where('status', TransactionStatus::POSTED->value)
                ->where('is_reconciled', false)
                ->get();

            foreach ($txns as $txn) {
                $this->mutationService->void($user, $txn, "CSV Import Batch #{$batch->id} rolled back");
            }

            $batch->forceFill(['status' => 'rolled_back'])->save();

            return $batch->refresh();
        });
    }

    private function detectDelimiter(string $contents): string
    {
        $firstLine = strtok($contents, "\r\n") ?: '';
        $counts = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
        ];
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    private function parseDate(string $raw, string $format): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $formats = $format !== 'auto'
            ? [$format]
            : ['Y-m-d', 'd/m/Y', 'm/d/Y', 'Y/m/d', 'd-m-Y'];

        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat('!'.$fmt, $trimmed);
                if ($dt !== null) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function cleanNumericString(string $raw): string
    {
        return str_replace([',', ' ', '$'], '', trim($raw));
    }

    private function tryParseDecimal(string $raw): ?BigDecimal
    {
        if ($raw === '') {
            return null;
        }
        try {
            $normalized = MoneyMathService::normalizeDecimal($raw, 4);

            return BigDecimal::of($normalized);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveFallbackCategoryId(User $user, CategoryDomainType $domain): int
    {
        /** @var int|null $id */
        $id = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', $domain->value)
            ->where('is_archived', false)
            ->orderBy('sort_order')
            ->value('id');

        if ($id === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                "Create at least one active {$domain->value} category before importing transactions.",
                422,
            );
        }

        return $id;
    }
}
