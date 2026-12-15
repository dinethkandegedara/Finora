<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Services\AmortizationScheduleService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('reconciles TV-15 12-month reducing balance, 36-month awkward principal, TV-16 flat rate, 0% loan and bullet maturity to exact 0.0000 closing principal', function (): void {
    $service = new AmortizationScheduleService;

    // 1. TV-15: P = 120,000, r = 12%, n = 12
    $tv15 = $service->buildSchedule(
        new LiabilityTermsDto(
            interestConvention: InterestConvention::REDUCING_BALANCE,
            principalOriginal: '120000.00',
            interestRate: '12.000000',
            paymentFrequency: PaymentFrequency::MONTHLY,
            termPeriods: 12,
        ),
        '2026-01-01',
    );
    expect($tv15->installments)->toHaveCount(12)
        ->and($tv15->installments[0]['scheduled_principal'])->toBe('9461.8500')
        ->and($tv15->installments[0]['scheduled_interest'])->toBe('1200.0000')
        ->and($tv15->installments[0]['closing_principal'])->toBe('110538.1500')
        ->and($tv15->installments[11]['scheduled_principal'])->toBe('10556.3500')
        ->and($tv15->installments[11]['scheduled_interest'])->toBe('105.5600')
        ->and($tv15->installments[11]['scheduled_total'])->toBe('10661.9100')
        ->and($tv15->installments[11]['closing_principal'])->toBe('0.0000')
        ->and($tv15->summary['total_principal'])->toBe('120000.0000')
        ->and($tv15->summary['total_interest'])->toBe('7942.2600');

    // 2. 36-month awkward principal (100,000.00 at 13.75%)
    $awkward = $service->buildSchedule(
        new LiabilityTermsDto(
            interestConvention: InterestConvention::REDUCING_BALANCE,
            principalOriginal: '100000.00',
            interestRate: '13.750000',
            paymentFrequency: PaymentFrequency::MONTHLY,
            termPeriods: 36,
        ),
        '2026-01-01',
    );
    expect($awkward->installments)->toHaveCount(36)
        ->and($awkward->installments[35]['closing_principal'])->toBe('0.0000')
        ->and($awkward->summary['total_principal'])->toBe('100000.0000');

    // 3. TV-16 24-month flat-rate lease
    $flat = $service->buildSchedule(
        new LiabilityTermsDto(
            interestConvention: InterestConvention::FLAT_RATE,
            principalOriginal: '240000.00',
            interestRate: '10.000000',
            paymentFrequency: PaymentFrequency::MONTHLY,
            termPeriods: 24,
        ),
        '2026-01-01',
    );
    expect($flat->installments)->toHaveCount(24)
        ->and($flat->installments[23]['closing_principal'])->toBe('0.0000')
        ->and($flat->summary['total_principal'])->toBe('240000.0000')
        ->and($flat->summary['total_interest'])->toBe('48000.0000')
        ->and($flat->summary['effective_apr_percent'])->toBe('19.75');

    // 4. 0% informal loan
    $zero = $service->buildSchedule(
        new LiabilityTermsDto(
            interestConvention: InterestConvention::REDUCING_BALANCE,
            principalOriginal: '1000.00',
            interestRate: '0.000000',
            paymentFrequency: PaymentFrequency::MONTHLY,
            termPeriods: 3,
        ),
        '2026-01-01',
    );
    expect($zero->installments[2]['closing_principal'])->toBe('0.0000')
        ->and($zero->summary['total_principal'])->toBe('1000.0000')
        ->and($zero->summary['total_interest'])->toBe('0.0000');

    // 5. Maturity bullet
    $bullet = $service->buildSchedule(
        new LiabilityTermsDto(
            interestConvention: InterestConvention::SIMPLE,
            principalOriginal: '50000.00',
            interestRate: '12.000000',
            paymentFrequency: PaymentFrequency::MATURITY_BULLET,
            termPeriods: 6,
        ),
        '2026-01-01',
        '2026-07-01',
    );
    expect($bullet->installments)->toHaveCount(1)
        ->and($bullet->installments[0]['closing_principal'])->toBe('0.0000');
});

it('regenerates future schedules for reduce_term and recast_installment without modifying paid rows and exposes preview API with 600-period cap', function (): void {
    $user = User::factory()->create();
    $service = app(AmortizationScheduleService::class);

    // Recast installment test
    $recastLoan = Liability::factory()->create([
        'user_id' => $user->id,
        'principal_original' => '120000.0000',
        'principal_outstanding' => '120000.0000',
        'interest_convention' => InterestConvention::REDUCING_BALANCE,
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'prepayment_mode' => PrepaymentMode::RECAST_INSTALLMENT,
    ]);
    $initial = $service->buildSchedule(LiabilityTermsDto::fromModel($recastLoan), '2026-01-01');
    $service->persistSchedule($recastLoan, $initial);

    // Mark installment 1 paid, then simulate a 50,000 advance principal prepayment
    LiabilitySchedule::query()
        ->withoutTenantScope()
        ->where('liability_id', $recastLoan->id)
        ->where('installment_number', 1)
        ->update(['status' => ScheduleStatus::PAID->value, 'paid_amount' => '10661.8500']);
    $recastLoan->update(['principal_outstanding' => '60538.1500']);

    $regenRecast = $service->regenerateFutureSchedule($recastLoan->refresh());
    expect($regenRecast->installments)->toHaveCount(11)
        ->and($regenRecast->installments[10]['closing_principal'])->toBe('0.0000')
        ->and((float) $regenRecast->summary['periodic_installment'])->toBeLessThan(10661.85);

    // Reduce term test -> keeps higher EMI and shortens remaining installments
    $reduceLoan = Liability::factory()->create([
        'user_id' => $user->id,
        'principal_original' => '120000.0000',
        'principal_outstanding' => '120000.0000',
        'interest_convention' => InterestConvention::REDUCING_BALANCE,
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'prepayment_mode' => PrepaymentMode::REDUCE_TERM,
    ]);
    $service->persistSchedule($reduceLoan, $service->buildSchedule(LiabilityTermsDto::fromModel($reduceLoan), '2026-01-01'));
    LiabilitySchedule::query()
        ->withoutTenantScope()
        ->where('liability_id', $reduceLoan->id)
        ->where('installment_number', 1)
        ->update(['status' => ScheduleStatus::PAID->value, 'paid_amount' => '10661.8500']);
    $reduceLoan->update(['principal_outstanding' => '50000.0000']);

    $regenReduce = $service->regenerateFutureSchedule($reduceLoan->refresh());
    $lastIdx = count($regenReduce->installments) - 1;
    expect(count($regenReduce->installments))->toBeLessThan(11)
        ->and($regenReduce->installments[$lastIdx]['closing_principal'])->toBe('0.0000');

    // Preview API + 600 cap guard
    $this->actingAs($user);
    $this->postJson('/api/v1/liabilities/preview-schedule', [
        'principal_original' => '120000',
        'interest_rate' => '12',
        'interest_convention' => 'reducing_balance',
        'term_periods' => 12,
    ])->assertOk()
        ->assertJsonPath('data.summary.total_principal', '120000.0000')
        ->assertJsonPath('data.summary.total_interest', '7942.2600');

    $this->postJson('/api/v1/liabilities/preview-schedule', [
        'principal_original' => '120000',
        'interest_rate' => '12',
        'interest_convention' => 'reducing_balance',
        'term_periods' => 601,
    ])->assertUnprocessable();
});
