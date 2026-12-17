<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('manages automation rules and scheduled report subscriptions via API', function (): void {
    $user = User::factory()->create();

    $ruleRes = $this->actingAs($user)->postJson('/api/v1/automation-rules', [
        'name' => 'Fuel Expense Auto-Rule',
        'priority' => 5,
        'conditions_json' => [['field' => 'description', 'op' => 'contains', 'value' => 'Fuel']],
        'actions_json' => [['type' => 'set_category', 'category_id' => 1]],
    ])->assertCreated();

    $ruleId = (int) $ruleRes->json('data.id');

    $this->actingAs($user)->getJson('/api/v1/automation-rules')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($user)->patchJson("/api/v1/automation-rules/{$ruleId}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->actingAs($user)->deleteJson("/api/v1/automation-rules/{$ruleId}")->assertOk();

    // Scheduled report subscription
    $subRes = $this->actingAs($user)->postJson('/api/v1/report-subscriptions', [
        'name' => 'Weekly Cash Flow Digest',
        'report_type' => 'cash_flow',
        'cadence' => 'weekly',
        'format' => 'pdf',
    ])->assertCreated();

    $subId = (int) $subRes->json('data.id');
    $this->actingAs($user)->getJson('/api/v1/report-subscriptions')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($user)->deleteJson("/api/v1/report-subscriptions/{$subId}")->assertOk();
});
