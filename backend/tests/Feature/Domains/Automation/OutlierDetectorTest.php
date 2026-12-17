<?php

declare(strict_types=1);

use App\Domains\Automation\Services\UnusualTransactionOutlierService;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('finora:process-recurring-schedules command exits cleanly', function (): void {
    $this->artisan('finora:process-recurring-schedules')->assertExitCode(0);
});

test('unusual transaction outlier detector runs cleanly on empty history', function (): void {
    $user = User::factory()->create();
    $flagged = app(UnusualTransactionOutlierService::class)->scanUser($user);
    expect($flagged)->toBe([]);
});
