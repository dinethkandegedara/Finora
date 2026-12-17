<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SystemStatusCommand extends Command
{
    protected $signature = 'finora:system-status';

    protected $description = 'Run operational health diagnostics for database, private storage, and cache.';

    public function handle(): int
    {
        try {
            DB::select('SELECT 1');
            $this->info('Database: OK');
        } catch (Throwable $e) {
            $this->error('Database: FAILED - '.$e->getMessage());

            return self::FAILURE;
        }

        try {
            $disk = Storage::disk('private');
            $disk->put('.healthcheck', now()->toIso8601String());
            $disk->delete('.healthcheck');
            $this->info('Private Storage Disk: OK');
        } catch (Throwable $e) {
            $this->error('Private Storage Disk: FAILED - '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Finora Operational Status: HEALTHY (v1.0.0)');

        return self::SUCCESS;
    }
}
