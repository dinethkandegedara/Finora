<?php

declare(strict_types=1);

namespace App\Shared\Http\Controllers;

use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class HealthController
{
    public const string APP_VERSION = '1.0.0-dev';

    public function __invoke(): JsonResponse
    {
        $databaseStatus = $this->checkDatabase();
        $storageStatus = $this->checkPrivateStorage();

        $allHealthy = $databaseStatus === 'up' && $storageStatus === 'up';

        $payload = [
            'status' => $allHealthy ? 'ok' : 'degraded',
            'checks' => [
                'database' => $databaseStatus,
                'storage' => $storageStatus,
            ],
            'version' => self::APP_VERSION,
            'timezone' => config('app.timezone'),
            'timestamp_utc' => now('UTC')->toIso8601String(),
        ];

        return ApiResponder::ok($payload, [], $allHealthy ? 200 : 503);
    }

    private function checkDatabase(): string
    {
        try {
            DB::select('SELECT 1');

            return 'up';
        } catch (Throwable) {
            return 'down';
        }
    }

    private function checkPrivateStorage(): string
    {
        $diskName = is_string(config('filesystems.disks.private.driver')) ? 'private' : 'local';
        $probePath = '.health-probe-'.Str::uuid().'.tmp';

        try {
            $disk = Storage::disk($diskName);
            $written = $disk->put($probePath, 'ok');
            $disk->delete($probePath);

            return $written ? 'up' : 'down';
        } catch (Throwable) {
            return 'down';
        }
    }
}
