<?php

declare(strict_types=1);

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use App\Shared\Exceptions\FinoraDomainException;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports tag and label CRUD, duplicate slug rejection, usage counts, and HasTags tenant guard', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $this->actingAs($userA);

    $tagId = (int) $this->postJson('/api/v1/tags', [
        'name' => 'Tax-Deductible',
        'tag_kind' => 'tag',
        'color_token' => '#10b981',
    ])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'tax-deductible')
        ->json('data.id');

    // Duplicate case-insensitive slug rejected
    $this->postJson('/api/v1/tags', [
        'name' => '  tax-deductible  ',
        'tag_kind' => 'label',
    ])->assertUnprocessable();

    // Create a label
    $this->postJson('/api/v1/tags', [
        'name' => 'Colombo Trip 2026',
        'tag_kind' => 'label',
    ])->assertCreated();

    // Attach tag via HasTags trait & verify usage_count
    $account = FinancialAccount::factory()->create(['user_id' => $userA->id]);
    $account->syncUserTags($userA, [$tagId]);

    $this->getJson('/api/v1/tags?search=tax')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.usage_count', 1);

    // Cross-tenant tag attachment rejected
    $tagB = Tag::query()->withoutTenantScope()->create([
        'user_id' => $userB->id,
        'name' => 'Secret B',
        'slug' => 'secret-b',
        'tag_kind' => 'tag',
        'color_token' => '#ef4444',
    ]);

    expect(fn () => $account->syncUserTags($userA, [$tagB->id]))
        ->toThrow(FinoraDomainException::class);

    // Update & delete detaches pivot cleanly
    $this->patchJson("/api/v1/tags/{$tagId}", ['name' => 'Tax Deductible 2026'])
        ->assertOk()
        ->assertJsonPath('data.slug', 'tax-deductible-2026');

    $this->deleteJson("/api/v1/tags/{$tagId}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect($account->tags()->count())->toBe(0);
});
