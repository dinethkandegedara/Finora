<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PawnRedemptionStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\PawnItem;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Models\PawnRenewal;
use App\Domains\Liabilities\Policies\PawnPledgePolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('creates pawn_pledges, pawn_items, and pawn_renewals with weight/karat CHECK constraints and tenant isolation', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $liability = Liability::factory()->create([
        'user_id' => $user->id,
        'liability_type' => LiabilityType::GOLD_PAWN,
        'principal_original' => '200000.0000',
        'principal_outstanding' => '200000.0000',
    ]);

    $pledge = PawnPledge::query()->create([
        'user_id' => $user->id,
        'liability_id' => $liability->id,
        'lender_name' => 'National Gold Bank',
        'branch_name' => 'Colombo Fort',
        'ticket_number' => 'GP-2026-001',
        'pawn_date' => '2026-01-01',
        'maturity_date' => '2026-07-01',
        'total_gross_weight_grams' => '18.5000',
        'total_net_gold_weight_grams' => '18.0000',
        'minimum_interest_days' => 15,
    ])->refresh();

    expect($pledge->redemption_status)->toBe(PawnRedemptionStatus::ACTIVE);

    $item = PawnItem::query()->create([
        'user_id' => $user->id,
        'pawn_pledge_id' => $pledge->id,
        'item_description' => '22K Gold Chain',
        'quantity' => 1,
        'karat_purity' => '22.00',
        'gross_weight_grams' => '18.5000',
        'stone_deduction_grams' => '0.5000',
        'net_gold_weight_grams' => '18.0000',
    ]);

    // Invalid karat > 24 rejected by CHECK
    expect(fn () => DB::table('pawn_items')->insert([
        'user_id' => $user->id,
        'pawn_pledge_id' => $pledge->id,
        'item_description' => 'Invalid 25K Ring',
        'karat_purity' => '25.00',
        'gross_weight_grams' => '5.0000',
        'net_gold_weight_grams' => '5.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // Net weight > gross weight rejected by CHECK
    expect(fn () => DB::table('pawn_items')->insert([
        'user_id' => $user->id,
        'pawn_pledge_id' => $pledge->id,
        'item_description' => 'Impossible Weight',
        'karat_purity' => '22.00',
        'gross_weight_grams' => '5.0000',
        'net_gold_weight_grams' => '6.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $renewal = PawnRenewal::query()->create([
        'user_id' => $user->id,
        'pawn_pledge_id' => $pledge->id,
        'renewal_date' => '2026-04-01',
        'previous_ticket_number' => 'GP-2026-001',
        'new_ticket_number' => 'GP-2026-002',
        'previous_maturity_date' => '2026-07-01',
        'new_maturity_date' => '2026-10-01',
        'interest_paid' => '8876.7100',
        'principal_reduced' => '50000.0000',
        'renewal_fee_paid' => '500.0000',
        'new_principal_balance' => '150000.0000',
    ]);

    expect($pledge->items)->toHaveCount(1)
        ->and($pledge->items->first()?->id)->toBe($item->id)
        ->and($pledge->renewals)->toHaveCount(1)
        ->and($pledge->renewals->first()?->id)->toBe($renewal->id);

    // Tenant isolation & policy
    $this->actingAs($other);
    expect(PawnPledge::query()->count())->toBe(0)
        ->and(PawnItem::query()->count())->toBe(0)
        ->and(PawnRenewal::query()->count())->toBe(0);
    expect((new PawnPledgePolicy)->view($other, $pledge))->toBeFalse()
        ->and((new PawnPledgePolicy)->view($user, $pledge))->toBeTrue();
});
