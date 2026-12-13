<?php

namespace App\Support;

/**
 * Spreadsheet formula injection: a cell that starts with = + - @ (or a tab / carriage return) is run as a formula by
 * Excel and friends. Anything a user typed (remarks, names) that goes into an exported file passes through here, which
 * prefixes such cells with an apostrophe so they are shown as text. Numbers are never passed through it.
 */
final class CsvSafe
{
    public static function cell(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
