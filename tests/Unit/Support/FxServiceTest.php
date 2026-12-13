<?php

use App\Services\Fx\FxRateSource;
use App\Services\Fx\FxRateUnavailable;
use App\Services\FxService;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Tests\TestCase;

uses(TestCase::class);

function fixedSource(?string $rate): FxRateSource
{
    return new class($rate) implements FxRateSource
    {
        public function __construct(private ?string $rate) {}

        public function rate(string $from, string $to, CarbonInterface $date): ?string
        {
            return $this->rate;
        }
    };
}

it('converts same-currency at rate 1 with no sources', function () {
    $result = (new FxService)->convert(Money::of(12345, 'USD'), 'USD');

    expect($result['rate'])->toBe('1')->and($result['money']->amountMinor)->toBe(12345);
});

it('refuses a cross-currency request when no rate exists', function () {
    (new FxService)->rate('USD', 'ZAR');
})->throws(FxRateUnavailable::class);

it('uses the first source that has a rate', function () {
    $fx = new FxService([fixedSource(null), fixedSource('18.5'), fixedSource('99')]);

    expect($fx->rate('USD', 'ZAR'))->toBe('18.5');
});

it('ignores non-positive or non-numeric rates', function () {
    $fx = new FxService([fixedSource('0'), fixedSource('abc'), fixedSource('2')]);

    expect($fx->rate('USD', 'ZAR'))->toBe('2');
});

it('converts across currencies with half-up rounding and reports the applied rate', function () {
    $fx = new FxService([fixedSource('18.5')]);
    $result = $fx->convert(Money::of(1000, 'USD'), 'ZAR'); // $10.00 -> R185.00

    expect($result['money']->amountMinor)->toBe(18500)
        ->and($result['money']->currency->code)->toBe('ZAR')
        ->and($result['rate'])->toBe('18.5');

    // 0.01 USD * 18.5 = 0.185 -> 18.5 cents -> rounds half up to 19
    expect($fx->convert(Money::of(1, 'USD'), 'ZAR')['money']->amountMinor)->toBe(19);
});

it('converts negative balances symmetrically', function () {
    $fx = new FxService([fixedSource('2')]);

    expect($fx->convert(Money::of(-250, 'USD'), 'ZAR')['money']->amountMinor)->toBe(-500);
});
