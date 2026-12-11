<?php

declare(strict_types=1);

use App\Support\Money;

it('parses exact decimal strings into nanodollars', function (string $input, int $expected) {
    expect(Money::fromDecimal($input))->toBe($expected);
})
    ->with([
        ['0.046125000', 46_125_000],
        ['5.00', 5_000_000_000],
        ['0.000000001', 1],
        ['12', 12_000_000_000],
        ['-0.5', -500_000_000],
    ]);

it('rejects amounts with more than nine decimals or garbage', function (string $input) {
    Money::fromDecimal($input);
})
    ->throws(InvalidArgumentException::class)
    ->with(['0.0000000001', 'abc', '1,00', '']);

it('round-trips to an exact nine-decimal string', function () {
    expect(Money::toDecimal(373_875_000))->toBe('0.373875000')
        ->and(Money::toDecimal(0))->toBe('0.000000000')
        ->and(Money::toDecimal(-1))->toBe('-0.000000001')
        ->and(Money::toDecimal(12_000_000_001))->toBe('12.000000001');
});

it('applies the 25% markup exactly and rounds up to the next nanodollar', function () {
    expect(Money::withMarkup(46_125_000, 25))->toBe(57_656_250)
        ->and(Money::withMarkup(1, 25))->toBe(2)
        ->and(Money::withMarkup(4, 25))->toBe(5)
        ->and(Money::withMarkup(0, 25))->toBe(0);
});

it('formats the exact amount with at least two decimals', function () {
    expect(Money::format(21_993_750))->toBe('$0.02199375')
        ->and(Money::format(46_125_000))->toBe('$0.046125')
        ->and(Money::format(2_000_000_000))->toBe('$2.00')
        ->and(Money::format(2_500_000_000))->toBe('$2.50')
        ->and(Money::format(1_234_000_000_001))->toBe('$1,234.000000001')
        ->and(Money::format(-57_656_250))->toBe('-$0.05765625')
        ->and(Money::format(0))->toBe('$0.00');
});
