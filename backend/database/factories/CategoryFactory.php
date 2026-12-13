<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst($this->faker->unique()->words(2, true));
        $domain = CategoryDomainType::EXPENSE;

        return [
            'user_id' => User::factory(),
            'ledger_account_id' => function (array $attrs) use ($name): int {
                $userId = (int) $attrs['user_id'];
                $domainVal = $attrs['domain_type'] instanceof CategoryDomainType
                    ? $attrs['domain_type']
                    : CategoryDomainType::from((string) ($attrs['domain_type'] ?? 'expense'));
                $type = $domainVal->ledgerAccountType();

                $ledger = LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $userId,
                    'code' => $domainVal->codePrefix().strtoupper(Str::random(8)),
                    'name' => (string) ($attrs['name'] ?? $name),
                    'account_type' => $type,
                    'normal_balance' => $type->normalBalance(),
                    'currency_code' => 'USD',
                    'system_key' => null,
                    'is_system' => false,
                    'is_active' => true,
                ]);

                return $ledger->id;
            },
            'parent_id' => null,
            'domain_type' => $domain,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'icon_key' => 'zmdi-label',
            'color_token' => '#14b6ff',
            'description' => null,
            'depth' => 0,
            'sort_order' => 0,
            'is_system' => false,
            'is_archived' => false,
            'archived_at' => null,
        ];
    }
}
