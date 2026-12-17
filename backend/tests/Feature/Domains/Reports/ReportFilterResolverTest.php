<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Reports\Services\ReportFilterResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('resolves standard presets, custom ranges, and configurable April-to-March financial year bounds', function (): void {
    $this->seed(\Database\Seeders\CurrencySeeder::class);
    $user = User::factory()->create();
    $user->financialProfile()->updateOrCreate(
        ['user_id' => $user->id],
        ['financial_year_start_month' => 4, 'base_currency_code' => 'LKR'],
    );
    $user->load('financialProfile');

    $resolver = app(ReportFilterResolver::class);
    $ref = CarbonImmutable::parse('2026-02-15');

    // In Feb 2026 with FY starting April, This FY is 2025-04-01 to 2026-03-31
    $fy = $resolver->resolve($user, ['preset' => 'this_financial_year'], $ref);
    expect($fy->dateFrom->format('Y-m-d'))->toBe('2025-04-01')
        ->and($fy->dateTo->format('Y-m-d'))->toBe('2026-03-31')
        ->and($fy->currencyCode)->toBe('LKR');

    // Last FY is 2024-04-01 to 2025-03-31
    $lastFy = $resolver->resolve($user, ['preset' => 'last_financial_year'], $ref);
    expect($lastFy->dateFrom->format('Y-m-d'))->toBe('2024-04-01')
        ->and($lastFy->dateTo->format('Y-m-d'))->toBe('2025-03-31');

    // Custom date range & CSV account_ids
    $custom = $resolver->resolve($user, [
        'date_from' => '2026-01-01',
        'date_to' => '2026-01-31',
        'account_ids' => '1,2,2',
    ], $ref);
    expect($custom->dateFrom->format('Y-m-d'))->toBe('2026-01-01')
        ->and($custom->dateTo->format('Y-m-d'))->toBe('2026-01-31')
        ->and($custom->accountIds)->toBe([1, 2]);
});
