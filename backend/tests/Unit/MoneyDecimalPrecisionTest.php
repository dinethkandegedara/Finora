<?php

declare(strict_types=1);

use Brick\Money\AllocationMode;
use Brick\Money\Money;

test('brick money preserves exact decimal precision for 0.10 + 0.20', function (): void {
    $a = Money::of('0.10', 'USD');
    $b = Money::of('0.20', 'USD');

    $sum = $a->plus($b);

    expect((string) $sum->getAmount())->toBe('0.30')
        ->and($sum->getCurrency()->getCurrencyCode())->toBe('USD');
});

test('brick money allocates 100.00 across 3 parts without losing pennies', function (): void {
    $total = Money::of('100.00', 'LKR');
    $parts = $total->allocate([1, 1, 1], AllocationMode::FloorToLargestRemainder);

    $amounts = array_map(static fn (Money $part): string => (string) $part->getAmount(), $parts);

    expect($amounts)->toBe(['33.34', '33.33', '33.33']);
});
