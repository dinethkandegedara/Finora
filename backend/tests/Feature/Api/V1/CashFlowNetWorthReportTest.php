<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('returns direct cash-flow statement and net worth statement', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/reports/cash-flow-statement?preset=this_month')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'meta',
                'operating' => ['inflows', 'outflows', 'net'],
                'investing' => ['inflows', 'outflows', 'net'],
                'financing' => ['inflows', 'outflows', 'net'],
                'net_cash_change',
            ],
        ]);

    $this->actingAs($user)->getJson('/api/v1/reports/net-worth-statement')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'meta',
                'current',
                'history',
            ],
        ]);
});
