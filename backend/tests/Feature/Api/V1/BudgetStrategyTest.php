<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Brick\Math\BigDecimal;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports ZBB unassigned tracking and sweep-to-savings, penny-exact 33.33/33.33/33.34 percentage allocation, invalid 99% rejection, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $this->actingAs($user);

    // 1. Rejects percentage rules summing to 99%
    $this->postJson('/api/v1/budgets', [
        'name' => 'Bad Pct',
        'methodology' => 'percentage',
        'currency_code' => 'USD',
        'percentage_rules_json' => ['needs' => '50.00', 'wants' => '30.00', 'savings' => '19.00'],
    ])->assertStatus(422);

    // 2. ZBB budget with $1000 expected income
    $zbb = $this->postJson('/api/v1/budgets', [
        'name' => 'ZBB Plan',
        'methodology' => 'zero_based',
        'currency_code' => 'USD',
        'expected_income_amount' => '1000.00',
    ])->assertCreated();
    $zbbId = (int) $zbb->json('data.id');
    $periodId = (int) $this->getJson("/api/v1/budgets/{$zbbId}/periods")->json('data.0.id');

    // Allocate $700 -> under_allocated by $300
    $this->putJson("/api/v1/budget-periods/{$periodId}/allocations", [
        'expected_income_amount' => '1000.00',
        'allocations' => [
            ['allocation_group' => 'needs', 'label' => 'Rent', 'planned_amount' => '700.00'],
        ],
    ])->assertOk();

    $this->getJson("/api/v1/budget-periods/{$periodId}/strategy-summary")
        ->assertOk()
        ->assertJsonPath('data.zbb_unassigned', '300.0000')
        ->assertJsonPath('data.zbb_status', 'under_allocated');

    // Sweep $300 remainder to emergency -> zbb_status becomes balanced (0.0000)
    $this->postJson("/api/v1/budget-periods/{$periodId}/auto-assign-zbb-remainder", [
        'allocation_group' => 'emergency',
        'label' => 'Emergency Reserve',
    ])->assertOk()
        ->assertJsonPath('data.strategy.zbb_unassigned', '0.0000')
        ->assertJsonPath('data.strategy.zbb_status', 'balanced');

    // 3. Percentage allocation with awkward 33.33/33.33/33.34 on $100.00 -> penny-exact sum = $100.0000
    $pct = $this->postJson('/api/v1/budgets', [
        'name' => 'Custom 3-Way',
        'methodology' => 'percentage',
        'currency_code' => 'USD',
        'expected_income_amount' => '100.00',
        'percentage_rules_json' => ['needs' => '33.33', 'wants' => '33.33', 'savings' => '33.34'],
    ])->assertCreated();
    $pctPeriodId = (int) $this->getJson('/api/v1/budgets/'.$pct->json('data.id').'/periods')->json('data.0.id');

    $applyRes = $this->postJson("/api/v1/budget-periods/{$pctPeriodId}/apply-percentage-targets")
        ->assertOk()
        ->assertJsonPath('data.strategy.zbb_unassigned', '0.0000')
        ->assertJsonPath('data.strategy.zbb_status', 'balanced');

    $sumTargets = BigDecimal::zero();
    foreach ($applyRes->json('data.strategy.group_breakdown') as $g) {
        $sumTargets = $sumTargets->plus(BigDecimal::of((string) $g['target_amount']));
    }
    expect($sumTargets->isEqualTo(BigDecimal::of('100.0000')))->toBeTrue();

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/budget-periods/{$periodId}/strategy-summary")->assertNotFound();
    $this->postJson("/api/v1/budget-periods/{$periodId}/auto-assign-zbb-remainder")->assertNotFound();
});
