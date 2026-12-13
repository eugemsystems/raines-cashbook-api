<?php

namespace App\Support\Audit;

/**
 * Tamper-evident hash chain for append-only ledgers (entry revisions and other
 * business audit rows, docs/SAAS-BACKEND-PLAN.md §21.7).
 *
 * Each row stores `prev_hash` (the previous row's `hash` in the same chain, or
 * null for the first) and `hash = SHA-256(prev_hash ‖ canonical_json(payload))`.
 * Changing, removing or reordering any earlier row breaks every hash after it,
 * which verify() reports. Pure functions — no database, no clock.
 */
final class HashChain
{
    /**
     * @param  array<string, mixed>  $payload  the row's own content, excluding prev_hash/hash
     */
    public static function hash(?string $previousHash, array $payload): string
    {
        return hash('sha256', ($previousHash ?? '').'|'.self::canonicalJson($payload));
    }

    /**
     * Walks rows in chain order and returns the position (0-based) of the first
     * row that does not verify, or null when the whole chain is intact.
     *
     * @param  iterable<array{prev_hash: string|null, hash: string, payload: array<string, mixed>}>  $rows
     */
    public static function firstBreak(iterable $rows): ?int
    {
        $previous = null;
        $position = 0;

        foreach ($rows as $row) {
            if (($row['prev_hash'] ?? null) !== $previous || ! hash_equals(self::hash($previous, $row['payload']), (string) $row['hash'])) {
                return $position;
            }

            $previous = $row['hash'];
            $position++;
        }

        return null;
    }

    /**
     * Stable JSON: keys sorted recursively, no escaping of slashes/unicode, so the
     * same data always hashes the same regardless of key order or PHP version.
     *
     * @param  array<mixed>  $value
     */
    public static function canonicalJson(array $value): string
    {
        return (string) json_encode(self::sortKeys($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
