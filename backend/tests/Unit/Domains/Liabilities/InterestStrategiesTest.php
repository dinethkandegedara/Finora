<?php

declare(strict_types=1);

use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Services\CustomRuleConfigValidator;
use App\Domains\Liabilities\Strategies\InterestStrategyFactory;
use App\Domains\Liabilities\Strategies\ReducingBalanceStrategy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

it('matches TV-13 simple interest ACT/365 vs ACT/360', function (): void {
    $factory = new InterestStrategyFactory;

    $terms365 = new LiabilityTermsDto(
        interestConvention: InterestConvention::SIMPLE,
        principalOriginal: '100000.00',
        interestRate: '12.000000',
        dayCountBasis: DayCountBasis::ACT_365,
    );
    $acc365 = $factory->make(InterestConvention::SIMPLE)->accrueInterest($terms365, '100000.00', '2026-01-01', '2026-04-11');
    expect($acc365->actualDays)->toBe(100)
        ->and($acc365->interestAmount)->toBe('3287.67');

    $terms360 = new LiabilityTermsDto(
        interestConvention: InterestConvention::SIMPLE,
        principalOriginal: '100000.00',
        interestRate: '12.000000',
        dayCountBasis: DayCountBasis::ACT_360,
    );
    $acc360 = $factory->make(InterestConvention::SIMPLE)->accrueInterest($terms360, '100000.00', '2026-01-01', '2026-04-11');
    expect($acc360->interestAmount)->toBe('3333.33');
});

it('matches TV-14 monthly compound interest over 12 months', function (): void {
    $factory = new InterestStrategyFactory;
    $terms = new LiabilityTermsDto(
        interestConvention: InterestConvention::COMPOUND,
        principalOriginal: '100000.00',
        interestRate: '12.000000',
        dayCountBasis: DayCountBasis::ACT_365,
        compoundingFrequency: CompoundingFrequency::MONTHLY,
    );

    // Exact 365 days = 1.000000 year -> m*t = 12 exact compounding periods
    $acc = $factory->make(InterestConvention::COMPOUND)->accrueInterest($terms, '100000.00', '2026-01-01', '2027-01-01');
    expect($acc->interestAmount)->toBe('12682.50')
        ->and($acc->breakdown['compounded_amount'])->toBe('112682.50');
});

it('matches TV-15 12-month reducing balance EMI and month-1 interest', function (): void {
    $strategy = new ReducingBalanceStrategy;
    $terms = new LiabilityTermsDto(
        interestConvention: InterestConvention::REDUCING_BALANCE,
        principalOriginal: '120000.00',
        interestRate: '12.000000',
        paymentFrequency: PaymentFrequency::MONTHLY,
        termPeriods: 12,
    );

    expect($strategy->calculatePeriodicInstallment($terms))->toBe('10661.85')
        ->and($strategy->periodicInterestForBalance($terms, '120000.00'))->toBe('1200.00');
});

it('matches TV-16 24-month flat-rate lease with exact Monthly IRR, Nominal APR and EAR disclosure', function (): void {
    $factory = new InterestStrategyFactory;
    $terms = new LiabilityTermsDto(
        interestConvention: InterestConvention::FLAT_RATE,
        principalOriginal: '240000.00',
        interestRate: '10.000000',
        paymentFrequency: PaymentFrequency::MONTHLY,
        termPeriods: 24,
    );

    $strategy = $factory->make(InterestConvention::FLAT_RATE);
    expect($strategy->calculatePeriodicInstallment($terms))->toBe('12000.00');

    $acc = $strategy->accrueInterest($terms, '240000.00', '2026-01-01', '2028-01-01');
    expect($acc->breakdown['total_flat_interest'])->toBe('48000.00')
        ->and($acc->monthlyIrrPercent)->toBe('1.513084')
        ->and($acc->nominalAprPercent)->toBe('18.16')
        ->and($acc->effectiveAprPercent)->toBe('19.75');
});

it('matches TV-18 gold pawn 15-day minimum floor early redemption and TV-20 overdue tiered escalation', function (): void {
    $factory = new InterestStrategyFactory;
    $strategy = $factory->make(InterestConvention::CUSTOM_TIERED);

    // TV-18: P = 100,000, r = 18% ACT/365, min_days = 15, ticket_fee = 250.00, redeemed Day 5
    $tv18Terms = new LiabilityTermsDto(
        interestConvention: InterestConvention::CUSTOM_TIERED,
        principalOriginal: '100000.00',
        interestRate: '18.000000',
        dayCountBasis: DayCountBasis::ACT_365,
        customRuleConfig: [
            'minimum_interest_days' => 15,
            'ticket_fee' => '250.00',
        ],
    );
    $tv18 = $strategy->accrueInterest($tv18Terms, '100000.00', '2026-01-01', '2026-01-06');
    $tv18Payoff = BigDecimal::of('100000.00')->plus($tv18->interestAmount)->plus($tv18->feesAmount)->toScale(2, RoundingMode::HalfUp);
    expect($tv18->actualDays)->toBe(5)
        ->and($tv18->effectiveDays)->toBe(15)
        ->and($tv18->interestAmount)->toBe('739.73')
        ->and($tv18->feesAmount)->toBe('250.00')
        ->and($tv18Payoff->__toString())->toBe('100989.73');

    // TV-20: P = 100,000, Days 1..90 at 18%, Days > 90 at 24% (ACT/365), redeemed Day 110
    $tv20Terms = new LiabilityTermsDto(
        interestConvention: InterestConvention::CUSTOM_TIERED,
        principalOriginal: '100000.00',
        interestRate: '18.000000',
        dayCountBasis: DayCountBasis::ACT_365,
        customRuleConfig: [
            'tiers' => [
                ['from_day' => 1, 'to_day' => 90, 'annual_rate' => '18.000000'],
                ['from_day' => 91, 'to_day' => null, 'annual_rate' => '24.000000'],
            ],
        ],
    );
    $tv20 = $strategy->accrueInterest($tv20Terms, '100000.00', '2026-01-01', '2026-04-21');
    $tv20Payoff = BigDecimal::of('100000.00')->plus($tv20->interestAmount)->toScale(2, RoundingMode::HalfUp);
    expect($tv20->actualDays)->toBe(110)
        ->and($tv20->interestAmount)->toBe('5753.42')
        ->and($tv20Payoff->__toString())->toBe('105753.42');
});

it('handles 0% interest cleanly across all 9 conventions without division-by-zero and rejects malformed custom rules', function (): void {
    $factory = new InterestStrategyFactory;

    foreach (InterestConvention::cases() as $convention) {
        $terms = new LiabilityTermsDto(
            interestConvention: $convention,
            principalOriginal: '12000.00',
            interestRate: '0.000000',
            termPeriods: 12,
        );
        $strategy = $factory->make($convention);
        $acc = $strategy->accrueInterest($terms, '12000.00', '2026-01-01', '2026-02-01');
        expect($acc->interestAmount)->toBe('0.00')
            ->and($strategy->calculatePeriodicInstallment($terms))->toBe('1000.00');
    }

    // Validator rejects overlapping tiers and > 10 tiers
    $validator = new CustomRuleConfigValidator;
    expect(fn () => $validator->validate([
        'tiers' => [
            ['from_day' => 1, 'to_day' => 30, 'annual_rate' => '18'],
            ['from_day' => 25, 'to_day' => 60, 'annual_rate' => '24'],
        ],
    ]))->toThrow(InvalidArgumentException::class);

    $elevenTiers = [];
    for ($i = 1; $i <= 11; $i++) {
        $elevenTiers[] = ['from_day' => $i, 'to_day' => $i, 'annual_rate' => '10'];
    }
    expect(fn () => $validator->validate(['tiers' => $elevenTiers]))
        ->toThrow(InvalidArgumentException::class);
});
