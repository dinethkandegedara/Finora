<?php

declare(strict_types=1);

use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('evaluates deterministic categorization rules with priority, BigDecimal thresholds, stop_on_match, and dry-run', function (): void {
    $user = User::factory()->create();
    $userB = User::factory()->create();

    $transportCat = Category::factory()->create(['user_id' => $user->id, 'name' => 'Transport']);
    $otherCat = Category::factory()->create(['user_id' => $user->id, 'name' => 'Misc']);
    $catB = Category::factory()->create(['user_id' => $userB->id, 'name' => 'B Cat']);

    $commuteTag = Tag::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'name' => 'Commute', 'slug' => 'commute', 'tag_kind' => 'tag', 'color_token' => '#3b82f6',
    ]);
    $highValTag = Tag::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'name' => 'High Value', 'slug' => 'high-value', 'tag_kind' => 'label', 'color_token' => '#ef4444',
    ]);

    $this->actingAs($user);

    // Cross-tenant category rejected
    $this->postJson('/api/v1/categorization-rules', [
        'name' => 'Bad Cross Tenant',
        'conditions_json' => [['field' => 'description', 'operator' => 'contains', 'value' => 'uber']],
        'assign_category_id' => $catB->id,
    ])->assertUnprocessable();

    // Priority 10: PickMe/Uber -> Transport + Commute tag, stop_on_match = false
    $rule1Id = (int) $this->postJson('/api/v1/categorization-rules', [
        'name' => 'Ride Hailing',
        'priority' => 10,
        'match_logic' => 'any',
        'conditions_json' => [
            ['field' => 'description', 'operator' => 'contains', 'value' => 'pickme'],
            ['field' => 'description', 'operator' => 'contains', 'value' => 'uber'],
        ],
        'assign_category_id' => $transportCat->id,
        'assign_tag_ids' => [$commuteTag->id],
        'stop_on_match' => false,
    ])->assertCreated()->json('data.id');

    // Priority 20: Amount >= 5000.00 -> appends High Value tag without overwriting Transport category
    $this->postJson('/api/v1/categorization-rules', [
        'name' => 'High Value Alert',
        'priority' => 20,
        'match_logic' => 'all',
        'conditions_json' => [
            ['field' => 'amount', 'operator' => 'gte', 'value' => '5000.00'],
            ['field' => 'transaction_type', 'operator' => 'equals', 'value' => 'expense'],
        ],
        'assign_category_id' => $otherCat->id,
        'assign_tag_ids' => [$highValTag->id],
        'stop_on_match' => true,
    ])->assertCreated();

    // Dry-run matches BOTH rules, keeps Transport category from rule 1, combines tags, and keeps hit_count = 0
    $this->postJson('/api/v1/categorization-rules/dry-run', [
        'description' => 'PICKME Airport Ride',
        'amount' => '5500.2500',
        'transaction_type' => 'expense',
    ])
        ->assertOk()
        ->assertJsonPath('data.matched', true)
        ->assertJsonPath('data.assign_category_id', $transportCat->id)
        ->assertJsonPath('data.assign_tag_ids', [$commuteTag->id, $highValTag->id]);

    expect(CategorizationRule::query()->withoutTenantScope()->findOrFail($rule1Id)->hit_count)->toBe(0);

    // Non-matching dry-run
    $this->postJson('/api/v1/categorization-rules/dry-run', [
        'description' => 'Coffee Shop',
        'amount' => '250.0000',
        'transaction_type' => 'expense',
    ])
        ->assertOk()
        ->assertJsonPath('data.matched', false);
});
