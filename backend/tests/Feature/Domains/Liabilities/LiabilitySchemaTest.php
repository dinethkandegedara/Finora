<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PaymentType;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilityPayment;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Policies\DebtReceivablePolicy;
use App\Domains\Liabilities\Policies\LiabilityPolicy;
use App\Domains\Transactions\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('exposes all liability enums with the specified values', function (): void {
    expect(LiabilityType::values())->toBe([
        'personal_loan', 'vehicle_lease', 'gold_pawn', 'credit_card',
        'borrowed_money', 'mortgage', 'business_personal_liability', 'custom',
    ])->and(InterestConvention::values())->toHaveCount(9)
        ->and(InterestConvention::CUSTOM_TIERED->value)->toBe('custom_tiered')
        ->and(DayCountBasis::values())->toBe(['act_365', 'act_360', '30_360', 'whole_months'])
        ->and(CompoundingFrequency::values())->toBe(['none', 'daily', 'monthly', 'quarterly', 'annual'])
        ->and(LiabilityStatus::values())->toBe(['active', 'paid_off', 'defaulted', 'settled_early', 'forfeited', 'closed'])
        ->and(PaymentType::values())->toBe(['regular', 'partial', 'advance_principal', 'interest_only', 'late_fee', 'early_settlement']);
});

it('creates liabilities, schedules, payments and receivables with working relations and defaults', function (): void {
    $user = User::factory()->create();
    $liability = Liability::factory()->create(['user_id' => $user->id])->refresh();

    expect($liability->liability_type)->toBe(LiabilityType::PERSONAL_LOAN)
        ->and($liability->status)->toBe(LiabilityStatus::ACTIVE)
        ->and($liability->day_count_basis)->toBe(DayCountBasis::ACT_365)
        ->and($liability->accrued_interest_unpaid)->toBe('0.0000')
        ->and($liability->ledgerAccount->id)->toBe($liability->ledger_account_id);

    $schedule = LiabilitySchedule::query()->create([
        'user_id' => $user->id,
        'liability_id' => $liability->id,
        'installment_number' => 1,
        'due_date' => '2026-02-01',
        'opening_principal' => '10000.0000',
        'scheduled_principal' => '788.4879',
        'scheduled_interest' => '100.0000',
        'scheduled_total' => '888.4879',
        'closing_principal' => '9211.5121',
    ]);
    expect($schedule->refresh()->status)->toBe(ScheduleStatus::UPCOMING);

    $tx = Transaction::factory()->create(['user_id' => $user->id]);
    $payment = LiabilityPayment::query()->create([
        'user_id' => $user->id,
        'liability_id' => $liability->id,
        'transaction_id' => $tx->id,
        'liability_schedule_id' => $schedule->id,
        'payment_date' => '2026-02-01',
        'payment_type' => PaymentType::REGULAR,
        'total_paid' => '888.4879',
        'principal_component' => '788.4879',
        'interest_component' => '100.0000',
        'fee_component' => '0.0000',
    ]);

    expect($liability->schedules)->toHaveCount(1)
        ->and($liability->payments->first()?->id)->toBe($payment->id)
        ->and($payment->transaction->id)->toBe($tx->id);

    $recv = DebtReceivable::factory()->create(['user_id' => $user->id])->refresh();
    expect($recv->status->value)->toBe('active')
        ->and($recv->interest_convention->value)->toBe('none');
});

it('enforces CHECK constraints on principal, rate and payment component sum', function (): void {
    $user = User::factory()->create();

    expect(fn () => Liability::factory()->create(['user_id' => $user->id, 'principal_original' => '0.0000']))
        ->toThrow(QueryException::class);
    expect(fn () => Liability::factory()->create(['user_id' => $user->id, 'principal_outstanding' => '-1.0000']))
        ->toThrow(QueryException::class);
    expect(fn () => Liability::factory()->create(['user_id' => $user->id, 'interest_rate' => '-0.500000']))
        ->toThrow(QueryException::class);

    $liability = Liability::factory()->create(['user_id' => $user->id]);
    $tx = Transaction::factory()->create(['user_id' => $user->id]);

    expect(fn () => DB::table('liability_payments')->insert([
        'user_id' => $user->id,
        'liability_id' => $liability->id,
        'transaction_id' => $tx->id,
        'payment_date' => '2026-02-01',
        'payment_type' => 'regular',
        'total_paid' => '100.0000',
        'principal_component' => '60.0000',
        'interest_component' => '30.0000',
        'fee_component' => '5.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DebtReceivable::factory()->create(['user_id' => $user->id, 'principal_lent' => '0.0000']))
        ->toThrow(QueryException::class);
    expect(fn () => DebtReceivable::factory()->create(['user_id' => $user->id, 'principal_outstanding' => '-5.0000']))
        ->toThrow(QueryException::class);
});

it('restricts deleting liabilities that have payments and isolates tenants with policies', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $liability = Liability::factory()->create(['user_id' => $user->id]);
    $tx = Transaction::factory()->create(['user_id' => $user->id]);
    LiabilityPayment::query()->create([
        'user_id' => $user->id,
        'liability_id' => $liability->id,
        'transaction_id' => $tx->id,
        'payment_date' => '2026-02-01',
        'payment_type' => PaymentType::INTEREST_ONLY,
        'total_paid' => '50.0000',
        'principal_component' => '0.0000',
        'interest_component' => '50.0000',
        'fee_component' => '0.0000',
    ]);
    $recv = DebtReceivable::factory()->create(['user_id' => $user->id]);

    expect(fn () => DB::table('liabilities')->where('id', $liability->id)->delete())
        ->toThrow(QueryException::class);

    $this->actingAs($other);
    expect(Liability::query()->count())->toBe(0)
        ->and(DebtReceivable::query()->count())->toBe(0)
        ->and(LiabilityPayment::query()->count())->toBe(0)
        ->and(LiabilitySchedule::query()->count())->toBe(0);

    $this->actingAs($user);
    expect(Liability::query()->count())->toBe(1)
        ->and(DebtReceivable::query()->count())->toBe(1);

    expect((new LiabilityPolicy)->view($other, $liability))->toBeFalse()
        ->and((new LiabilityPolicy)->view($user, $liability))->toBeTrue()
        ->and((new DebtReceivablePolicy)->update($other, $recv))->toBeFalse()
        ->and((new DebtReceivablePolicy)->delete($user, $recv))->toBeTrue();
});
