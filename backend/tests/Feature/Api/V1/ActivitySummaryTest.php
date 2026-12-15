<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates an income activity and logs a summary with optional atomic income ledger posting', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $account = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
    ]);
    $category = Category::factory()->create([
        'user_id' => $user->id,
        'domain_type' => CategoryDomainType::INCOME,
    ]);

    $actRes = $this->actingAs($user)
        ->postJson('/api/v1/activities', [
            'name' => 'PickMe Delivery',
            'activity_type' => 'food_delivery',
            'currency_code' => 'USD',
        ])
        ->assertCreated();
    $actId = (int) $actRes->json('data.id');

    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'act-sum-1')
        ->postJson("/api/v1/activities/{$actId}/summaries", [
            'period_start_date' => '2026-12-08',
            'period_end_date' => '2026-12-14',
            'gross_revenue' => '520.00',
            'operating_costs' => '95.00',
            'distance_km' => '240',
            'working_hours' => '25',
            'trip_or_job_count' => 48,
            'post_income_to_account_id' => $account->id,
            'income_category_id' => $category->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.gross_revenue', '520.0000');

    expect($account->fresh()?->current_balance)->toBe('520.0000');
});
