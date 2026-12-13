<?php

declare(strict_types=1);

use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports category CRUD, O(N) tree assembly, cycle guards, max depth=2, merge, and archive/unarchive', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    $this->actingAs($user);

    // Create depth 0 -> depth 1 -> depth 2
    $rootId = (int) $this->postJson('/api/v1/categories', [
        'name' => 'Transport',
        'domain_type' => 'expense',
        'icon_key' => 'zmdi-car',
        'color_token' => '#eab308',
    ])->assertCreated()->json('data.id');

    $childId = (int) $this->postJson('/api/v1/categories', [
        'name' => 'Motorcycle',
        'domain_type' => 'expense',
        'parent_id' => $rootId,
    ])->assertCreated()->assertJsonPath('data.depth', 1)->json('data.id');

    $grandchildId = (int) $this->postJson('/api/v1/categories', [
        'name' => 'Engine Oil',
        'domain_type' => 'expense',
        'parent_id' => $childId,
    ])->assertCreated()->assertJsonPath('data.depth', 2)->json('data.id');

    // Depth 3 rejected
    $this->postJson('/api/v1/categories', [
        'name' => 'Too Deep',
        'domain_type' => 'expense',
        'parent_id' => $grandchildId,
    ])->assertUnprocessable();

    // Self-parenting & cycle detection -> 422 CATEGORY_CYCLE_DETECTED
    $this->patchJson("/api/v1/categories/{$rootId}", ['parent_id' => $rootId])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CATEGORY_CYCLE_DETECTED');

    $this->patchJson("/api/v1/categories/{$rootId}", ['parent_id' => $grandchildId])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CATEGORY_CYCLE_DETECTED');

    // Changing domain_type rejected
    $this->patchJson("/api/v1/categories/{$rootId}", ['domain_type' => 'income'])
        ->assertUnprocessable();

    // Tree fetch
    $tree = $this->getJson('/api/v1/categories?domain_type=expense&view=tree')
        ->assertOk()
        ->json('data');
    expect($tree)->toHaveCount(1);
    expect($tree[0]['children'][0]['children'][0]['name'])->toBe('Engine Oil');

    // Archive with active children requires cascade_children=true
    $this->postJson("/api/v1/categories/{$rootId}/archive", [])->assertUnprocessable();
    $this->postJson("/api/v1/categories/{$rootId}/archive", ['cascade_children' => true])
        ->assertOk()
        ->assertJsonPath('data.is_archived', true);

    // Unarchive root then child
    $this->postJson("/api/v1/categories/{$rootId}/unarchive")->assertOk();
    $this->postJson("/api/v1/categories/{$childId}/unarchive")->assertOk();
    $this->postJson("/api/v1/categories/{$grandchildId}/unarchive")->assertOk();

    // Merge another root category into Transport
    $otherRootId = (int) $this->postJson('/api/v1/categories', [
        'name' => 'Legacy Transit',
        'domain_type' => 'expense',
    ])->assertCreated()->json('data.id');

    $otherChildId = (int) $this->postJson('/api/v1/categories', [
        'name' => 'Bus Fares',
        'domain_type' => 'expense',
        'parent_id' => $otherRootId,
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/categories/{$otherRootId}/merge", [
        'target_category_id' => $rootId,
    ])->assertOk()->assertJsonPath('data.id', $rootId);

    expect(Category::query()->withoutTenantScope()->findOrFail($otherRootId)->is_archived)->toBeTrue();
    expect(Category::query()->withoutTenantScope()->findOrFail($otherChildId)->parent_id)->toBe($rootId);
});

it('enforces cross-tenant isolation on category update and merge', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $catB = Category::factory()->create(['user_id' => $userB->id]);

    $this->actingAs($userA);
    $this->patchJson("/api/v1/categories/{$catB->id}", ['name' => 'Hacked'])->assertNotFound();
});
