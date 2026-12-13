<?php

declare(strict_types=1);

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\LedgerAccountType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports all 4 category domains with matching ledger account types and parent/child relations', function (): void {
    $user = User::factory()->create();

    foreach (CategoryDomainType::cases() as $domain) {
        $cat = Category::factory()->create([
            'user_id' => $user->id,
            'domain_type' => $domain,
            'name' => ucfirst($domain->value).' Root',
        ]);

        expect($cat->ledgerAccount->account_type)->toBe($domain->ledgerAccountType());
        expect($cat->depth)->toBe(0);
    }

    $parent = Category::factory()->create([
        'user_id' => $user->id,
        'domain_type' => CategoryDomainType::EXPENSE,
        'name' => 'Food & Dining',
    ]);
    $child = Category::factory()->create([
        'user_id' => $user->id,
        'domain_type' => CategoryDomainType::EXPENSE,
        'parent_id' => $parent->id,
        'name' => 'Groceries',
        'depth' => 1,
    ]);

    expect($child->parent?->id)->toBe($parent->id);
    expect($parent->children()->count())->toBe(1);
    expect($child->ledgerAccount->account_type)->toBe(LedgerAccountType::EXPENSE);

    // ON DELETE RESTRICT blocks deleting parent with children
    expect(fn () => $parent->delete())->toThrow(QueryException::class);
});

it('enforces tenant isolation on Category via BelongsToUser and CategoryPolicy', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $catA = Category::factory()->create(['user_id' => $userA->id]);
    Category::factory()->create(['user_id' => $userB->id]);

    $this->actingAs($userA);
    expect(Category::query()->count())->toBe(1);
    expect($userA->can('view', $catA))->toBeTrue();
    expect($userB->can('view', $catA))->toBeFalse();
});
