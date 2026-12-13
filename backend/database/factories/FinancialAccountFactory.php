<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FinancialAccount>
 */
class FinancialAccountFactory extends Factory
{
    protected $model = FinancialAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ledger_account_id' => function (array $attributes): int {
                /** @var int $userId */
                $userId = $attributes['user_id'];
                $type = $attributes['account_type'] instanceof AccountType
                    ? $attributes['account_type']
                    : AccountType::from((string) ($attributes['account_type'] ?? 'bank'));
                $ledgerType = $type->ledgerAccountType();

                $ledger = LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $userId,
                    'code' => 'FA-'.strtoupper(Str::random(8)),
                    'name' => (string) ($attributes['name'] ?? 'Factory Account'),
                    'account_type' => $ledgerType,
                    'normal_balance' => $ledgerType->normalBalance(),
                    'currency_code' => (string) ($attributes['currency_code'] ?? 'USD'),
                    'is_system' => false,
                    'is_active' => true,
                ]);

                return $ledger->id;
            },
            'name' => fake()->words(2, true).' Account',
            'account_type' => AccountType::BANK,
            'currency_code' => 'USD',
            'institution_name' => fake()->company(),
            'account_number_masked' => '**** '.fake()->numerify('####'),
            'opening_balance' => '0.0000',
            'opening_balance_date' => now()->toDateString(),
            'current_balance' => '0.0000',
            'include_in_net_worth' => true,
            'include_in_budget_pool' => true,
            'is_liquid' => true,
            'metadata' => null,
            'color_token' => null,
            'icon_key' => null,
            'sort_order' => 0,
            'is_archived' => false,
            'archived_at' => null,
        ];
    }
}
