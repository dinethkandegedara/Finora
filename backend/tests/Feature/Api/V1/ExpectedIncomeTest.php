<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('tracks expected incomes with zero ledger effect, supports partial and full receipts, deposit matching without double-posting, overdue status, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Business Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
    ]);
    $incomeCat = app(CategoryManagementService::class)->create($user, [
        'name' => 'Freelance Retainer',
        'domain_type' => CategoryDomainType::INCOME->value,
    ]);

    $source = IncomeSource::query()->create([
        'user_id' => $user->id,
        'name' => 'Client A Retainer',
        'income_type' => 'freelance',
        'stability_type' => 'variable',
        'pay_cadence' => 'monthly',
        'default_currency_code' => 'USD',
        'default_financial_account_id' => $bank->id,
        'default_category_id' => $incomeCat->id,
    ]);

    $this->actingAs($user);

    // 1. Create overdue expected invoice -> ZERO ledger effect
    $expRes = $this->postJson('/api/v1/expected-incomes', [
        'income_source_id' => $source->id,
        'title' => 'Invoice #1042',
        'expected_date' => '2026-11-15',
        'currency_code' => 'USD',
        'expected_gross_amount' => '1000.00',
        'expected_net_amount' => '1000.00',
        'probability_percent' => 90,
    ]);

    $expRes->assertCreated()
        ->assertJsonPath('data.status', 'expected')
        ->assertJsonPath('data.effective_status', 'overdue')
        ->assertJsonPath('data.is_overdue', true);

    $bank->refresh();
    expect($bank->current_balance)->toBe('0.0000');

    $expId = (int) $expRes->json('data.id');

    // 2. Partial receipt of 400 -> status becomes partially_received, bank += 400
    $partRes = $this->withHeader('Idempotency-Key', 'exp-rec-1')
        ->postJson("/api/v1/expected-incomes/{$expId}/receive", [
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-10',
            'gross_amount' => '400.00',
        ]);

    $partRes->assertCreated()
        ->assertJsonPath('data.expected_income.status', 'partially_received')
        ->assertJsonPath('data.expected_income.received_net_amount', '400.0000')
        ->assertJsonPath('data.expected_income.progress_percent', 40);

    $bank->refresh();
    expect($bank->current_balance)->toBe('400.0000');

    // 3. Post standalone income record of 600, then match it without double-posting cash!
    $standalone = $this->withHeader('Idempotency-Key', 'inc-match-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $source->id,
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-14',
            'gross_amount' => '600.00',
        ])->assertCreated();

    $recordId = (int) $standalone->json('data.id');
    $bank->refresh();
    expect($bank->current_balance)->toBe('1000.0000');

    $matchRes = $this->postJson("/api/v1/expected-incomes/{$expId}/match-record", [
        'income_record_id' => $recordId,
    ]);

    $matchRes->assertOk()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.received_net_amount', '1000.0000')
        ->assertJsonPath('data.variance_net_amount', '0.0000')
        ->assertJsonPath('data.progress_percent', 100);

    // Balance MUST stay 1000.0000 (zero double-posting!)
    $bank->refresh();
    expect($bank->current_balance)->toBe('1000.0000');
    LedgerInvariantAssertions::assertLedgerBalanced($user);

    // 4. Cross-tenant denial
    $this->actingAs($other);
    $this->patchJson("/api/v1/expected-incomes/{$expId}", ['title' => 'Hack'])->assertNotFound();
    $this->postJson("/api/v1/expected-incomes/{$expId}/match-record", ['income_record_id' => $recordId])->assertNotFound();
});
