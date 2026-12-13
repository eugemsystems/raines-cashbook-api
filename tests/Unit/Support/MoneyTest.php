<?php

use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Tests\TestCase;

uses(TestCase::class);

it('formats minor units as a decimal string', function (int $minor, string $currency, string $expected) {
    config(['platform.currencies.JPY' => ['exponent' => 0, 'symbol' => '¥', 'name' => 'Yen']]);

    expect(Money::of($minor, $currency)->toDecimalString())->toBe($expected);
})->with([
    [12345, 'USD', '123.45'],
    [5, 'USD', '0.05'],
    [0, 'USD', '0.00'],
    [100, 'USD', '1.00'],
    [-250, 'USD', '-2.50'],
    [-5, 'USD', '-0.05'],
    [1500, 'JPY', '1500'],
]);

it('exposes the API shape', function () {
    expect(Money::of(12345, 'usd')->toArray())->toBe(['amount_minor' => 12345, 'currency' => 'USD', 'formatted' => '123.45']);
});

it('adds, subtracts and negates in the same currency', function () {
    $a = Money::of(1000, 'USD');
    $b = Money::of(250, 'USD');

    expect($a->add($b)->amountMinor)->toBe(1250)
        ->and($a->subtract($b)->amountMinor)->toBe(750)
        ->and($b->subtract($a)->isNegative())->toBeTrue()
        ->and($a->negate()->amountMinor)->toBe(-1000)
        ->and(Money::zero('USD')->isZero())->toBeTrue()
        ->and($a->isPositive())->toBeTrue()
        ->and($a->equals(Money::of(1000, 'USD')))->toBeTrue()
        ->and($a->equals(Money::of(1000, 'ZAR')))->toBeFalse();
});

it('refuses to combine different currencies', function () {
    Money::of(100, 'USD')->add(Money::of(100, 'ZAR'));
})->throws(InvalidArgumentException::class, 'convert first');

it('builds from a decimal string', function () {
    expect(Money::fromDecimal('123.45', 'USD')->amountMinor)->toBe(12345)
        ->and(Money::fromDecimal('-1.5', 'USD')->amountMinor)->toBe(-150);
});

it('rejects a bad decimal string', function () {
    Money::fromDecimal('abc', 'USD');
})->throws(InvalidAmountException::class);

it('knows the supported currencies', function () {
    expect(Currency::isSupported('zwg'))->toBeTrue()
        ->and(Currency::isSupported('XXX'))->toBeFalse()
        ->and(Currency::supportedCodes())->toContain('USD', 'ZWG', 'ZAR')
        ->and(Currency::default()->code)->toBe('USD')
        ->and(Currency::of('ZWG')->exponent)->toBe(2);
});

it('rejects an unsupported currency', function () {
    Currency::of('XXX');
})->throws(InvalidArgumentException::class, 'Unsupported currency');
