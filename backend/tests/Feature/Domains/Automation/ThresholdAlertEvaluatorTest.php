<?php

declare(strict_types=1);

use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Automation\Services\ThresholdAlertEvaluatorService;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('evaluates low account balance thresholds with BigDecimal and deduplicates alerts', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    app(AccountManagementService::class)->create($user, [
        'name' => 'Daily Cash',
        'account_type' => 'cash',
        'currency_code' => 'USD',
        'opening_balance' => '250.00',
    ]);

    $evaluator = app(ThresholdAlertEvaluatorService::class);
    expect($evaluator->evaluateUserAccounts($user, '500.00'))->toBe(1);
    expect($evaluator->evaluateUserAccounts($user, '500.00'))->toBe(0);
});
