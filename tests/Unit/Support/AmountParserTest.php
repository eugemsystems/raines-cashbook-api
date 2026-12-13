<?php

use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use Tests\TestCase;

uses(TestCase::class);

dataset('valid amounts', [
    'plain integer' => ['890', 89000],
    'decimal' => ['12.50', 1250],
    'one decimal digit' => ['0.5', 50],
    'leading dot' => ['.25', 25],
    'trailing dot' => ['7.', 700],
    'thousands comma' => ['1,000', 100000],
    'big thousands comma with decimals' => ['12,345,678.50', 1234567850],
    'addition' => ['100+200', 30000],
    'precedence' => ['100+200*3', 70000],
    'brackets' => ['(100+200)*3', 90000],
    'nested brackets' => ['((50+25))/2', 3750],
    'subtraction' => ['500-125.5', 37450],
    'division rounds half up (up)' => ['10/3', 333],
    'division rounds half up (tie)' => ['0.005', 1],
    'x as multiply' => ['3x4', 1200],
    'unicode multiply' => ['3×4', 1200],
    'spaces ignored' => [' 100 + 200 * 3 ', 70000],
    'unary plus' => ['+5', 500],
    'double negative' => ['5--3', 800],
    'unary minus inside brackets' => ['10+(-3)', 700],
    'rounds down past the exponent' => ['1.234', 123],
]);

it('parses valid amounts to minor units', function (string $input, int $expected) {
    expect((new AmountParser)->parse($input, Currency::of('USD')))->toBe($expected);
})->with('valid amounts');

dataset('invalid amounts', [
    'empty' => [''],
    'blank' => ['   '],
    'zero' => ['0'],
    'negative' => ['-5'],
    'expression to zero' => ['5-5'],
    'rounds to zero' => ['0.004'],
    'letters' => ['abc'],
    'mixed letters' => ['12a'],
    'divide by zero' => ['5/0'],
    'divide by zero expression' => ['5/(2-2)'],
    'unclosed bracket' => ['(5+2'],
    'unopened bracket' => ['5+2)'],
    'dangling operator' => ['5+'],
    'leading operator' => ['*5'],
    'double operator' => ['5**2'],
    'stray comma' => ['5,5'],
    'bad comma group' => ['1,00'],
    'two dots' => ['1.2.3'],
    'php injection' => ['system("ls")'],
    'eval-like' => ['1;phpinfo()'],
    'sql-like' => ["1' OR '1'='1"],
    'too large' => ['99999999999999'],
    'too large by multiplication' => ['9999999999*9999999999'],
    'exponent notation' => ['1e5'],
    'hex' => ['0x10'],
]);

it('refuses invalid amounts with a user-safe message', function (string $input) {
    (new AmountParser)->parse($input, Currency::of('USD'));
})->with('invalid amounts')->throws(InvalidAmountException::class);

it('refuses a runaway-long or too-deep input', function () {
    (new AmountParser)->parse(str_repeat('1+', 200).'1');
})->throws(InvalidAmountException::class, 'too long');

it('refuses deeply nested brackets', function () {
    (new AmountParser)->parse(str_repeat('(', 40).'1'.str_repeat(')', 40));
})->throws(InvalidAmountException::class, 'too complicated');

it('allows non-positive results only when asked (balances)', function () {
    $parser = new AmountParser;

    expect($parser->parse('-5', Currency::of('USD'), allowNonPositive: true))->toBe(-500)
        ->and($parser->parse('0', Currency::of('USD'), allowNonPositive: true))->toBe(0);
});

it('tryParse returns null instead of throwing', function () {
    $parser = new AmountParser;

    expect($parser->tryParse('100+200*3'))->toBe(70000)
        ->and($parser->tryParse('nope'))->toBeNull();
});

it('honours the currency exponent', function () {
    config(['platform.currencies.JPY' => ['exponent' => 0, 'symbol' => '¥', 'name' => 'Yen']]);

    expect((new AmountParser)->parse('1500', Currency::of('JPY')))->toBe(1500)
        ->and((new AmountParser)->parse('10/4', Currency::of('JPY')))->toBe(3);
});

it('enforces the configured maximum amount', function () {
    config(['platform.max_amount_minor' => 1000]);

    expect((new AmountParser)->parse('10', Currency::of('USD')))->toBe(1000);
    (new AmountParser)->parse('10.01', Currency::of('USD'));
})->throws(InvalidAmountException::class, 'too large');
