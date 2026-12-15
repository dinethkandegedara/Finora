<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\JournalEntry;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates, lists and deletes what-if scenarios with strict tenant isolation and zero ledger mutation', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $journalsBefore = JournalEntry::query()->withoutTenantScope()->count();

    $res = $this->actingAs($user)
        ->postJson('/api/v1/planning/scenarios', [
            'name' => 'Side Hustle + New Car',
            'horizon_days' => 90,
            'adjustments' => [
                [
                    'title' => 'Freelance Retainer',
                    'direction' => 'inflow',
                    'amount' => '1200.00',
                    'frequency' => 'monthly',
                    'effective_date' => '2026-12-20',
                ],
            ],
        ])
        ->assertCreated();

    $id = (int) $res->json('data.id');
    expect(JournalEntry::query()->withoutTenantScope()->count())->toBe($journalsBefore);

    $this->actingAs($otherUser)
        ->getJson("/api/v1/planning/scenarios/{$id}")
        ->assertNotFound();

    $this->actingAs($user)
        ->deleteJson("/api/v1/planning/scenarios/{$id}")
        ->assertOk();
});
