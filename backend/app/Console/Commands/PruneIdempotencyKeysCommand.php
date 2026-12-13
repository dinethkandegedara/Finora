<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Shared\Services\IdempotencyService;
use Illuminate\Console\Command;

class PruneIdempotencyKeysCommand extends Command
{
    protected $signature = 'finora:prune-idempotency-keys';

    protected $description = 'Prune expired HTTP Idempotency-Key replay records from idempotency_records.';

    public function handle(IdempotencyService $service): int
    {
        $deleted = $service->pruneExpired();
        $this->info(sprintf('Pruned %d expired idempotency record(s).', $deleted));

        return self::SUCCESS;
    }
}
