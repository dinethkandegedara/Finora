<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Enums\LedgerAccountType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('maps all 9 AccountTypes accurately to LedgerAccountType, liquidity, and budget pool defaults', function (): void {
    expect(AccountType::cases())->toHaveCount(9)
        ->and(AccountType::CREDIT_CARD->ledgerAccountType())->toBe(LedgerAccountType::LIABILITY)
        ->and(AccountType::CASH->ledgerAccountType())->toBe(LedgerAccountType::ASSET)
        ->and(AccountType::FIXED_DEPOSIT->defaultIsLiquid())->toBeFalse()
        ->and(AccountType::FIXED_DEPOSIT->defaultIncludeInBudgetPool())->toBeFalse()
        ->and(AccountType::INVESTMENT->defaultIncludeInBudgetPool())->toBeFalse()
        ->and(AccountType::SAVINGS->defaultIsLiquid())->toBeTrue();
});

it('enforces BelongsToUser isolation and ON DELETE RESTRICT on ledger_account_id', function (): void {
    $prov = app(UserProvisioningService::class);
    $userA = $prov->provision(['name' => 'A', 'email' => 'fa-a@example.com', 'password' => 'StrongPass#2026!']);
    $userB = $prov->provision(['name' => 'B', 'email' => 'fa-b@example.com', 'password' => 'StrongPass#2026!']);

    $accountA = FinancialAccount::factory()->create(['user_id' => $userA->id, 'currency_code' => 'USD']);
    FinancialAccount::factory()->create(['user_id' => $userB->id, 'currency_code' => 'USD']);

    $this->actingAs($userB);
    expect(FinancialAccount::query()->count())->toBe(1)
        ->and(FinancialAccount::query()->find($accountA->id))->toBeNull();

    // ON DELETE RESTRICT protects referenced ledger_account_id
    expect(fn () => DB::table('ledger_accounts')->where('id', $accountA->ledger_account_id)->delete())
        ->toThrow(QueryException::class);
});
