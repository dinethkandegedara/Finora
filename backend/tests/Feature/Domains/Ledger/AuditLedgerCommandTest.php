<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('finora:audit-ledger verifies zero-sum double-entry integrity cleanly', function (): void {
    $this->artisan('finora:audit-ledger')
        ->expectsOutputToContain('Ledger audit PASSED')
        ->assertExitCode(0);
});
