<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Jobs;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\ImportBatch;
use App\Domains\Transactions\Services\CsvTransactionImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessTransactionImportBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  list<int>  $includeDuplicateRowIds
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $batchId,
        public readonly array $includeDuplicateRowIds = [],
        public readonly ?int $defaultExpenseCategoryId = null,
        public readonly ?int $defaultIncomeCategoryId = null,
    ) {
        $this->onQueue('imports');
    }

    public function handle(CsvTransactionImportService $importService): void
    {
        $user = User::query()->findOrFail($this->userId);
        $batch = ImportBatch::query()->withoutTenantScope()->findOrFail($this->batchId);

        $importService->executeCommit(
            $user,
            $batch,
            $this->includeDuplicateRowIds,
            $this->defaultExpenseCategoryId,
            $this->defaultIncomeCategoryId,
        );
    }
}
