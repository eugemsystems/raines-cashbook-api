<?php

use App\Support\Audit\HashChain;

function chainOf(array $payloads): array
{
    $rows = [];
    $previous = null;

    foreach ($payloads as $payload) {
        $hash = HashChain::hash($previous, $payload);
        $rows[] = ['prev_hash' => $previous, 'hash' => $hash, 'payload' => $payload];
        $previous = $hash;
    }

    return $rows;
}

it('hashes deterministically regardless of key order', function () {
    expect(HashChain::hash(null, ['a' => 1, 'b' => ['y' => 2, 'x' => 3]]))
        ->toBe(HashChain::hash(null, ['b' => ['x' => 3, 'y' => 2], 'a' => 1]));
});

it('depends on the previous hash and on the payload', function () {
    $base = HashChain::hash(null, ['a' => 1]);

    expect(HashChain::hash('x', ['a' => 1]))->not->toBe($base)
        ->and(HashChain::hash(null, ['a' => 2]))->not->toBe($base)
        ->and(strlen($base))->toBe(64);
});

it('verifies an intact chain, including an empty one', function () {
    expect(HashChain::firstBreak([]))->toBeNull()
        ->and(HashChain::firstBreak(chainOf([['n' => 1], ['n' => 2], ['n' => 3]])))->toBeNull();
});

it('detects a modified row at its position', function () {
    $rows = chainOf([['n' => 1], ['n' => 2], ['n' => 3]]);
    $rows[1]['payload']['n'] = 99;

    expect(HashChain::firstBreak($rows))->toBe(1);
});

it('detects a deleted row', function () {
    $rows = chainOf([['n' => 1], ['n' => 2], ['n' => 3]]);
    unset($rows[1]);

    expect(HashChain::firstBreak(array_values($rows)))->toBe(1);
});

it('detects reordered rows and a rewritten first row', function () {
    $rows = chainOf([['n' => 1], ['n' => 2], ['n' => 3]]);

    expect(HashChain::firstBreak([$rows[0], $rows[2], $rows[1]]))->toBe(1);

    $rows[0]['payload']['n'] = 7;
    expect(HashChain::firstBreak($rows))->toBe(0);
});

it('keeps list order significant but sorts object keys', function () {
    expect(HashChain::hash(null, ['l' => [1, 2]]))->not->toBe(HashChain::hash(null, ['l' => [2, 1]]));
});
