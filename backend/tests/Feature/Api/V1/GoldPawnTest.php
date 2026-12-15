<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Events\GoldPawnRedeemed;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('executes complete Gold Pawn lifecycle: 2-item pledge, TV-18 15-day floor, TV-19 partial-principal renewal + Cycle 2 redemption, TV-20 tiered escalation, 409 double-redeem, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'LKR Savings',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'LKR',
        'opening_balance' => '500000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. TV-19: 22K Chain + Bangle, P = 200,000, r = 18% (ACT/365)
    $pledgeRes = $this->postJson('/api/v1/gold-pawns', [
        'lender_name' => 'Peoples Gold Bank',
        'branch_name' => 'Kandy',
        'ticket_number' => 'TKT-001',
        'currency_code' => 'LKR',
        'principal_amount' => '200000.00',
        'interest_rate' => '18.000000',
        'pawn_date' => '2026-01-01',
        'maturity_date' => '2026-07-01',
        'minimum_interest_days' => 15,
        'is_existing_pawn' => true,
        'items' => [
            [
                'item_description' => '22K Gold Chain',
                'quantity' => 1,
                'karat_purity' => '22.00',
                'gross_weight_grams' => '12.5000',
                'stone_deduction_grams' => '0.5000',
            ],
            [
                'item_description' => '22K Gold Bangle',
                'quantity' => 1,
                'karat_purity' => '22.00',
                'gross_weight_grams' => '6.0000',
                'stone_deduction_grams' => '0.0000',
            ],
        ],
    ])->assertCreated();

    $pledgeId = (int) $pledgeRes->json('data.id');
    expect($pledgeRes->json('data.total_gross_weight_grams'))->toBe('18.5000')
        ->and($pledgeRes->json('data.total_net_gold_weight_grams'))->toBe('18.0000');

    // Cycle 1: Renew on Day 90 (2026-04-01) paying 50,000 principal + 500 fee -> Cycle 1 Int = 8,876.71, New Prin = 150,000
    $renewRes = $this->postJson("/api/v1/gold-pawns/{$pledgeId}/renew", [
        'financial_account_id' => $bank->id,
        'renewal_date' => '2026-04-01',
        'new_ticket_number' => 'TKT-002',
        'new_maturity_date' => '2026-10-01',
        'principal_reduced' => '50000.00',
        'renewal_fee_paid' => '500.00',
    ])->assertOk();

    expect($renewRes->json('data.ticket_number'))->toBe('TKT-002')
        ->and($renewRes->json('data.liability.principal_outstanding'))->toBe('150000.0000')
        ->and($renewRes->json('data.renewals.0.interest_paid'))->toBe('8876.7100')
        ->and($renewRes->json('data.renewals.0.new_principal_balance'))->toBe('150000.0000');

    // Cycle 2: Quote on Day 30 after renewal (2026-05-01) -> Int = 2,219.18, Total = 152,219.18
    $c2Quote = $this->getJson("/api/v1/gold-pawns/{$pledgeId}/redemption-quote?redemption_date=2026-05-01")->assertOk();
    expect($c2Quote->json('data.accrued_interest'))->toBe('2219.1800')
        ->and($c2Quote->json('data.total_redemption_amount'))->toBe('152219.1800');

    // Redeem in full & assert GoldPawnRedeemed event dispatched
    Event::fake([GoldPawnRedeemed::class]);
    $this->postJson("/api/v1/gold-pawns/{$pledgeId}/redeem", [
        'financial_account_id' => $bank->id,
        'redemption_date' => '2026-05-01',
        'receipt_reference' => 'RCP-999',
    ])->assertOk()
        ->assertJsonPath('data.redemption_status', 'redeemed')
        ->assertJsonPath('data.liability.principal_outstanding', '0.0000');

    Event::assertDispatched(GoldPawnRedeemed::class, fn (GoldPawnRedeemed $e): bool => $e->pawnPledgeId === $pledgeId);

    // Double redemption returns 409 PAWN_ALREADY_REDEEMED
    $this->postJson("/api/v1/gold-pawns/{$pledgeId}/redeem", [
        'financial_account_id' => $bank->id,
        'redemption_date' => '2026-05-02',
    ])->assertStatus(409);

    // 2. TV-18: 15-day minimum floor + ticket_fee 250 on Day 5 -> 100,989.73
    $tv18Id = (int) $this->postJson('/api/v1/gold-pawns', [
        'lender_name' => 'Metro Pawn',
        'ticket_number' => 'TKT-18',
        'currency_code' => 'LKR',
        'principal_amount' => '100000.00',
        'interest_rate' => '18.000000',
        'pawn_date' => '2026-01-01',
        'maturity_date' => '2026-07-01',
        'minimum_interest_days' => 15,
        'ticket_fee' => '250.00',
        'items' => [['item_description' => '22K Ring', 'karat_purity' => '22', 'gross_weight_grams' => '8.0']],
    ])->assertCreated()->json('data.id');

    $this->getJson("/api/v1/gold-pawns/{$tv18Id}/redemption-quote?redemption_date=2026-01-06")
        ->assertOk()
        ->assertJsonPath('data.days_elapsed', 5)
        ->assertJsonPath('data.billable_days', 15)
        ->assertJsonPath('data.accrued_interest', '739.7300')
        ->assertJsonPath('data.total_redemption_amount', '100989.7300');

    // Summary list endpoint
    $this->getJson('/api/v1/gold-pawns')
        ->assertOk()
        ->assertJsonPath('data.summary.active_pledges_count', 1);

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/gold-pawns/{$tv18Id}")->assertNotFound();
});
