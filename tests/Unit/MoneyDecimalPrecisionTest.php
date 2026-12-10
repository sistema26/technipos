<?php

use App\Support\Money;

it('adds decimals without IEEE-754 floating-point drift', function () {
    expect(Money::add('0.10', '0.20'))->toBe('0.30')
        ->and(Money::add('0.1', '0.2', 2))->toBe('0.30')
        ->and(Money::add('19.99', '0.01'))->toBe('20.00')
        ->and(Money::add('1,250.45', '749.55'))->toBe('2000.00')
        ->and(Money::add(100, '25.50'))->toBe('125.50')
        ->and(Money::add('-10.25', '10.25'))->toBe('0.00');
});

it('subtracts and multiplies accurately at 2 and 4 decimal scales', function () {
    expect(Money::sub('100.00', '33.33'))->toBe('66.67')
        ->and(Money::sub('10.0000', '2.3456', 4))->toBe('7.6544')
        ->and(Money::mul('19.99', '3'))->toBe('59.97')
        ->and(Money::mul('2.0000', '24.0000', 4))->toBe('48.0000')
        ->and(Money::mul('48.0000', '20.8333', 2))->toBe('1000.00');
});

it('applies exact HALF_UP rounding for positive, negative, and zero values', function () {
    expect(Money::round('1.005', 2))->toBe('1.01')
        ->and(Money::round('1.004', 2))->toBe('1.00')
        ->and(Money::round('1.015', 2))->toBe('1.02')
        ->and(Money::round('2.5', 0))->toBe('3')
        ->and(Money::round('-1.005', 2))->toBe('-1.01')
        ->and(Money::round('-1.004', 2))->toBe('-1.00')
        ->and(Money::round('-0.0001', 2))->toBe('0.00')
        ->and(Money::round('12.34565', 4))->toBe('12.3457')
        ->and(Money::round('12.34564', 4))->toBe('12.3456');
});

it('computes 4-decimal unit costs and presentation conversion cost division accurately', function () {
    // 2 Cajas x 24 = 48 base units; total cost C$ 1,008.00 => C$ 21.0000 per base unit
    $baseQty = Money::mul('2', '24', Money::QUANTITY_SCALE);
    $unitCost = Money::div('1008.00', $baseQty, Money::QUANTITY_SCALE);

    expect($baseQty)->toBe('48.0000')
        ->and($unitCost)->toBe('21.0000');

    // Non-terminating division rounds HALF_UP to 4 decimals
    expect(Money::div('100.00', '3', 4))->toBe('33.3333')
        ->and(Money::div('200.00', '3', 4))->toBe('66.6667')
        ->and(Money::div('500.00', '24', 4))->toBe('20.8333');

    // Weighted average cost: (12 * 20.0000 + 48 * 21.0000) / 60 = 1248 / 60 = 20.8000
    $oldVal = Money::mul('12.0000', '20.0000', 8);
    $inVal = Money::mul('48.0000', '21.0000', 8);
    $weightedAvg = Money::div(Money::add($oldVal, $inVal, 8), '60.0000', Money::QUANTITY_SCALE);

    expect($weightedAvg)->toBe('20.8000');
});

it('calculates percentages and gross profit margins accurately', function () {
    expect(Money::percentage('250.00', '15'))->toBe('37.50')
        ->and(Money::percentage('33.33', '15'))->toBe('5.00')
        ->and(Money::marginPercent('100.00', '65.00'))->toBe('35.00')
        ->and(Money::marginPercent('2215.00', '1411.60'))->toBe('36.27')
        ->and(Money::marginPercent('0.00', '10.00'))->toBe('0.00')
        ->and(Money::marginPercent('-50.00', '10.00'))->toBe('0.00');
});

it('compares decimals accurately across scales', function () {
    expect(Money::compare('10.0000', '10', 4))->toBe(0)
        ->and(Money::compare('10.0001', '10.0000', 4))->toBe(1)
        ->and(Money::compare('9.9999', '10.0000', 4))->toBe(-1)
        ->and(Money::compare('0.30', Money::add('0.10', '0.20'), 2))->toBe(0);
});

it('formats currency amounts with thousands separators without float conversion', function () {
    expect(Money::format('1250', 'C$ '))->toBe('C$ 1,250.00')
        ->and(Money::format('1250'))->toBe('C$1,250.00')
        ->and(Money::format('1250.5', 'C$ '))->toBe('C$ 1,250.50')
        ->and(Money::format('-1250.505', 'C$ '))->toBe('-C$ 1,250.51')
        ->and(Money::format('12345678.905', 'C$ '))->toBe('C$ 12,345,678.91')
        ->and(Money::format('0', 'C$ '))->toBe('C$ 0.00')
        ->and(Money::format('48.5', '', 4))->toBe('48.5000');
});

it('rejects invalid decimal values, division by zero, and negative rounding scales', function () {
    expect(fn () => Money::div('100.00', '0'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::normalize('not-a-number'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::normalize(''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::round('10.50', -1))->toThrow(InvalidArgumentException::class);
});
