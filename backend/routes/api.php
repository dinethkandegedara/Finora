<?php

declare(strict_types=1);

use App\Domains\Reference\Http\Controllers\ReferenceController;
use App\Shared\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('reference')
        ->middleware('throttle:60,1')
        ->group(function (): void {
            Route::get('/currencies', [ReferenceController::class, 'currencies'])
                ->name('api.v1.reference.currencies');
            Route::get('/countries', [ReferenceController::class, 'countries'])
                ->name('api.v1.reference.countries');
            Route::get('/timezones', [ReferenceController::class, 'timezones'])
                ->name('api.v1.reference.timezones');
        });
});
