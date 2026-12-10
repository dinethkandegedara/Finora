<?php

declare(strict_types=1);

use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', static function (): JsonResponse {
        return ApiResponder::ok([
            'status' => 'ok',
            'app' => config('app.name'),
            'timezone' => config('app.timezone'),
            'timestamp_utc' => now('UTC')->toIso8601String(),
        ]);
    })->name('api.v1.health');
});
