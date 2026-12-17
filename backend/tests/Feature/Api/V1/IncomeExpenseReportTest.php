<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('returns income statement and expense breakdown with decimal-safe summaries', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/reports/income-statement?preset=this_month')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'meta' => ['date_from', 'date_to', 'preset', 'currency_code'],
                'summary' => ['total_income', 'total_expenses', 'net_surplus', 'savings_rate_pct'],
                'income_by_category',
                'expenses_by_category',
            ],
        ]);

    $this->actingAs($user)->getJson('/api/v1/reports/expense-breakdown?preset=this_month')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'meta',
                'total_expenses',
                'by_category',
                'top_merchants',
            ],
        ]);
});
