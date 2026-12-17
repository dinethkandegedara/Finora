<?php

declare(strict_types=1);

use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('dispatches deduplicated document expiry reminders and marks notifications read', function (): void {
    $user = User::factory()->create();

    FinancialDocument::factory()->create([
        'user_id' => $user->id,
        'title' => 'Vehicle Insurance Policy',
        'expires_at' => now()->addDays(10)->format('Y-m-d'),
    ]);

    // First dispatch creates 1 alert
    $this->actingAs($user)->postJson('/api/v1/notifications/dispatch-reminders')
        ->assertOk()
        ->assertJsonPath('data.dispatched_count', 1);

    // Second dispatch is deduplicated (0 new)
    $this->actingAs($user)->postJson('/api/v1/notifications/dispatch-reminders')
        ->assertOk()
        ->assertJsonPath('data.dispatched_count', 0);

    // List shows 1 unread
    $this->actingAs($user)->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 1);

    // Mark all read
    $this->actingAs($user)->postJson('/api/v1/notifications/read-all')->assertOk();

    $this->actingAs($user)->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 0);
});
