<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('normalizes merchant names uniquely, calculates subscription monthly/annual run-rate, detects price hikes on payment, and excludes cancelled subs', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $subCat = app(CategoryManagementService::class)->create($user, [
        'name' => 'Subscriptions',
        'domain_type' => CategoryDomainType::EXPENSE->value,
    ]);

    // Merchant normalization uniqueness
    $m1 = Merchant::query()->create(['user_id' => $user->id, 'name' => '  Keells  Super  ']);
    expect($m1->normalized_name)->toBe('keells super');
    expect(fn () => Merchant::query()->create(['user_id' => $user->id, 'name' => 'keells super']))
        ->toThrow(QueryException::class);

    $this->actingAs($user);

    // 1. Monthly $10 (= $120/yr) + Annual $120 (= $120/yr) => Total $240/yr, $20/mo
    $monthly = $this->postJson('/api/v1/subscriptions', [
        'name' => 'Music Stream',
        'category_id' => $subCat->id,
        'financial_account_id' => $bank->id,
        'billing_cycle' => 'monthly',
        'amount' => '10.00',
        'currency_code' => 'USD',
        'start_date' => '2026-01-01',
        'next_billing_date' => '2026-12-20',
    ])->assertCreated();

    $annual = $this->postJson('/api/v1/subscriptions', [
        'name' => 'Cloud Drive',
        'category_id' => $subCat->id,
        'financial_account_id' => $bank->id,
        'billing_cycle' => 'annual',
        'amount' => '120.00',
        'currency_code' => 'USD',
        'start_date' => '2026-01-01',
        'next_billing_date' => '2027-01-01',
    ])->assertCreated();

    $this->getJson('/api/v1/subscriptions/summary')
        ->assertOk()
        ->assertJsonPath('data.active_count', 2)
        ->assertJsonPath('data.annual_equivalent_base', '240.0000')
        ->assertJsonPath('data.monthly_equivalent_base', '20.0000');

    // 2. Pay Music Stream at $12 (+20% price hike!) -> advances next_billing_date to 2027-01-20 & posts expense
    $monthlyId = (int) $monthly->json('data.id');
    $this->withHeader('Idempotency-Key', 'sub-pay-1')
        ->postJson("/api/v1/subscriptions/{$monthlyId}/pay", [
            'amount' => '12.00',
            'payment_date' => '2026-12-20',
        ])
        ->assertCreated()
        ->assertJsonPath('data.price_change_detected', true)
        ->assertJsonPath('data.price_delta_percent', '20.00')
        ->assertJsonPath('data.subscription.previous_amount', '10.0000')
        ->assertJsonPath('data.subscription.amount', '12.0000')
        ->assertJsonPath('data.subscription.next_billing_date', '2027-01-20');

    $bank->refresh();
    expect($bank->current_balance)->toBe('988.0000');
    LedgerInvariantAssertions::assertLedgerBalanced($user);

    // 3. Cancel Cloud Drive -> removed from active run-rate (leaves Music Stream $12/mo = $144/yr)
    $annualId = (int) $annual->json('data.id');
    $this->deleteJson("/api/v1/subscriptions/{$annualId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->getJson('/api/v1/subscriptions/summary')
        ->assertOk()
        ->assertJsonPath('data.active_count', 1)
        ->assertJsonPath('data.annual_equivalent_base', '144.0000')
        ->assertJsonPath('data.monthly_equivalent_base', '12.0000')
        ->assertJsonPath('data.price_hike_count', 1);

    // 4. Cross-tenant denial
    $this->actingAs($other);
    $this->patchJson("/api/v1/subscriptions/{$monthlyId}", ['name' => 'Hack'])->assertNotFound();
    $this->postJson("/api/v1/subscriptions/{$monthlyId}/pay")->assertNotFound();
});
