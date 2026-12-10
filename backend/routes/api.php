<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', static function (): JsonResponse {
        return response()->json([
            'data' => [
                'status' => 'ok',
                'app' => config('app.name'),
                'timezone' => config('app.timezone'),
                'timestamp_utc' => now('UTC')->toIso8601String(),
            ],
        ]);
    })->name('api.v1.health');
});
