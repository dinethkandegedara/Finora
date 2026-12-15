<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('handles FIFO multi-lot buy/sell with realized capital gain, 10-decimal crypto precision, market price updates, dividend income, oversell 422, and ledger balance', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $brokerage = app(AccountManagementService::class)->create($user, [
        'name' => 'Brokerage Cash',
        'account_type' => AccountType::INVESTMENT->value,
        'currency_code' => 'USD',
        'opening_balance' => '10000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // Lot 1: Buy 10 AAPL @ 100 = 1000
    $buy1 = $this->postJson('/api/v1/investments/buy', [
        'financial_account_id' => $brokerage->id,
        'name' => 'Apple Inc.',
        'asset_type' => 'stock',
        'ticker_symbol' => 'AAPL',
        'cost_basis_method' => 'fifo',
        'trade_date' => '2026-01-10',
        'quantity' => '10',
        'unit_price' => '100',
    ])->assertCreated();
    $holdingId = (int) $buy1->json('data.id');

    // Lot 2: Buy 10 AAPL @ 150 = 1500 -> brokerage cash drops by 2500 total
    $this->postJson('/api/v1/investments/buy', [
        'holding_id' => $holdingId,
        'financial_account_id' => $brokerage->id,
        'trade_date' => '2026-02-10',
        'quantity' => '10',
        'unit_price' => '150',
    ])->assertCreated();
    expect($brokerage->refresh()->current_balance)->toBe('7500.0000');

    // FIFO Sell 12 AAPL @ 200 -> consumes 10@100 + 2@150 = 1300 cost basis; proceeds = 2400; realized gain = 1100!
    $sellRes = $this->postJson('/api/v1/investments/sell', [
        'holding_id' => $holdingId,
        'financial_account_id' => $brokerage->id,
        'trade_date' => '2026-03-10',
        'quantity' => '12',
        'unit_price' => '200',
    ])->assertOk();
    expect($sellRes->json('data.sale_summary.cost_basis_relieved'))->toBe('1300.0000')
        ->and($sellRes->json('data.sale_summary.realized_gain_loss'))->toBe('1100.0000')
        ->and($sellRes->json('data.holding.total_quantity'))->toBe('8.0000000000');

    // Oversell rejected 422
    $this->postJson('/api/v1/investments/sell', [
        'holding_id' => $holdingId,
        'financial_account_id' => $brokerage->id,
        'trade_date' => '2026-03-11',
        'quantity' => '9',
        'unit_price' => '200',
    ])->assertUnprocessable();

    // Update price & record dividend
    $this->postJson("/api/v1/investments/{$holdingId}/price", [
        'unit_price' => '210',
        'price_date' => '2026-03-15',
    ])->assertOk()
        ->assertJsonPath('data.market_value', '1680.0000');

    $this->postJson("/api/v1/investments/{$holdingId}/income", [
        'financial_account_id' => $brokerage->id,
        'income_date' => '2026-03-20',
        'amount' => '50.00',
    ])->assertCreated();

    // 10-decimal crypto buy
    $this->postJson('/api/v1/investments/buy', [
        'financial_account_id' => $brokerage->id,
        'name' => 'Bitcoin',
        'asset_type' => 'cryptocurrency',
        'ticker_symbol' => 'BTC',
        'trade_date' => '2026-03-21',
        'quantity' => '0.0045123400',
        'unit_price' => '60000.00',
    ])->assertCreated()
        ->assertJsonPath('data.total_quantity', '0.0045123400');

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);
});
