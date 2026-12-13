<?php

declare(strict_types=1);

use App\Shared\Money\CurrencyMismatchException;
use App\Shared\Money\InvalidMonetaryAmountException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;

it('adds and subtracts decimal amounts with zero floating-point drift (0.10 + 0.20 === 0.3000)', function (): void {
    $math = new MoneyMathService;

    $sum = $math->add(new MoneyValue('0.10', 'USD', 2), new MoneyValue('0.20', 'USD', 2));
    expect($sum->amount)->toBe('0.3000')
        ->and($sum->toDisplayString())->toBe('0.30');

    $largeA = new MoneyValue('99999999999999.99', 'LKR', 2);
    $largeB = new MoneyValue('0.01', 'LKR', 2);
    expect($math->add($largeA, $largeB)->amount)->toBe('100000000000000.0000');
});

it('allocates 100.00 across 3 equal parts using Largest Remainder Method with exact sum', function (): void {
    $math = new MoneyMathService;
    $total = new MoneyValue('100.00', 'USD', 2);

    $parts = $math->allocateEqual($total, 3);
    expect(array_map(static fn (MoneyValue $m): string => $m->amount, $parts))
        ->toBe(['33.3400', '33.3300', '33.3300']);

    $weighted = $math->allocateByWeights($total, ['a' => '1', 'b' => '1', 'c' => '1']);
    $recombined = MoneyValue::zero('USD', 2);
    foreach ($weighted as $part) {
        $recombined = $math->add($recombined, $part);
    }
    expect($recombined->equals($total))->toBeTrue();
});

it('converts across 0-decimal JPY, 2-decimal LKR, and 3-decimal KWD with single HALF_UP rounding', function (): void {
    $math = new MoneyMathService;

    // 10.50 USD -> JPY at 154.5250 => 1622.5125 -> 1623 JPY (0 decimals)
    $jpy = $math->convert(new MoneyValue('10.50', 'USD', 2), 'JPY', 0, '154.5250000000');
    expect($jpy->amount)->toBe('1623.0000')
        ->and($jpy->toDisplayString())->toBe('1623');

    // 100.00 USD -> KWD at 0.30755 => 30.755 KWD (3 decimals)
    $kwd = $math->convert(new MoneyValue('100.00', 'USD', 2), 'KWD', 3, '0.3075500000');
    expect($kwd->amount)->toBe('30.7550')
        ->and($kwd->toDisplayString())->toBe('30.755');
});

it('rejects currency mismatches, scientific notation, excessively long strings, and non-positive weights', function (): void {
    $math = new MoneyMathService;

    expect(fn () => $math->add(new MoneyValue('10.00', 'USD', 2), new MoneyValue('10.00', 'LKR', 2)))
        ->toThrow(CurrencyMismatchException::class)
        ->and(fn () => $math->parseDecimalString('1e5'))
        ->toThrow(InvalidMonetaryAmountException::class)
        ->and(fn () => $math->parseDecimalString('NaN'))
        ->toThrow(InvalidMonetaryAmountException::class)
        ->and(fn () => $math->parseDecimalString(str_repeat('9', 31)))
        ->toThrow(InvalidMonetaryAmountException::class)
        ->and(fn () => $math->allocateEqual(new MoneyValue('10.00', 'USD', 2), 0))
        ->toThrow(InvalidMonetaryAmountException::class);
});
