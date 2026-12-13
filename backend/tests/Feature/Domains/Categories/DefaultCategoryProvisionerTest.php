<?php

declare(strict_types=1);

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Services\DefaultCategoryProvisioner;
use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('automatically provisions all 4 starter category domains on user registration and is idempotent', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Starter Cat User',
        'email' => 'startercat@example.com',
        'password' => 'StrongPass#2026!',
        'password_confirmation' => 'StrongPass#2026!',
        'country_code' => 'LK',
    ])->assertCreated();

    /** @var User $user */
    $user = User::query()->where('email', 'startercat@example.com')->firstOrFail();

    $categories = Category::query()
        ->withoutTenantScope()
        ->with(['parent', 'ledgerAccount'])
        ->where('user_id', $user->id)
        ->get();

    expect($categories->where('domain_type', CategoryDomainType::INCOME)->count())->toBe(8);
    expect($categories->where('domain_type', CategoryDomainType::EXPENSE)->count())->toBe(20);
    expect($categories->where('domain_type', CategoryDomainType::ASSET)->count())->toBe(6);
    expect($categories->where('domain_type', CategoryDomainType::LIABILITY)->count())->toBe(7);

    $groceries = $categories->firstWhere('slug', 'groceries');
    expect($groceries)->not->toBeNull();
    expect($groceries->depth)->toBe(1);
    expect($groceries->parent?->slug)->toBe('food-dining');
    expect($groceries->ledgerAccount->currency_code)->toBe('LKR');

    // Idempotent re-run creates 0 duplicates
    $secondRun = app(DefaultCategoryProvisioner::class)->provisionForUser($user);
    expect($secondRun)->toBe(0);
    expect(Category::query()->withoutTenantScope()->where('user_id', $user->id)->count())->toBe(41);
});
