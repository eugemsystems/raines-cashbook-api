<?php

namespace App\Services\Zimra;

use RuntimeException;

/**
 * The byte-exact parts of ZIMRA fiscalisation: the strings a device signs, the hash chain, the signature and the
 * QR code. Pure functions, checked against ZIMRA's published test vectors (tests/Fixtures/zimra-vectors.json).
 * Amounts are whole cents throughout.
 */
class Signing
{
    private const COUNTER_ORDER = ['SaleByTax' => 1, 'SaleTaxByTax' => 2, 'CreditNoteByTax' => 3, 'CreditNoteTaxByTax' => 4, 'DebitNoteByTax' => 5, 'DebitNoteTaxByTax' => 6, 'BalanceByMoneyType' => 7];

    private const MONEY_ORDER = ['Cash' => 1, 'Card' => 2, 'MobileWallet' => 3, 'Coupon' => 4, 'Credit' => 5, 'BankTransfer' => 6, 'Other' => 7];

    /**
     * What a receipt's signature is made over.
     *
     * @param  list<array{taxCode: string|null, taxPercent: float|int|null, taxID: int, taxAmount: int, salesAmountWithTax: int}>  $taxes  amounts in cents
     */
    public static function receiptString(int $deviceId, string $type, string $currency, int $globalNo, string $date, int $totalMinor, array $taxes, ?string $previousHash): string
    {
        usort($taxes, fn (array $a, array $b): int => [$a['taxID'], (string) ($a['taxCode'] ?? '')] <=> [$b['taxID'], (string) ($b['taxCode'] ?? '')]);

        $block = '';

        foreach ($taxes as $tax) {
            $block .= ($tax['taxCode'] ?? '').self::percent($tax['taxPercent']).$tax['taxAmount'].$tax['salesAmountWithTax'];
        }

        return $deviceId.strtoupper($type).strtoupper($currency).$globalNo.$date.$totalMinor.$block.($previousHash ?? '');
    }

    /**
     * What closing a fiscal day is signed over. Zero counters are left out.
     *
     * @param  list<array{type: string, currency: string, taxPercent: float|int|null, taxID: int|null, moneyType: string|null, valueMinor: int}>  $counters
     */
    public static function fiscalDayString(int $deviceId, int $dayNo, string $date, array $counters): string
    {
        $out = $deviceId.$dayNo.$date;

        foreach (self::sortedCounters($counters) as $c) {
            $out .= strtoupper($c['type']).strtoupper($c['currency']).self::percent($c['taxPercent']).($c['type'] === 'BalanceByMoneyType' ? strtoupper((string) $c['moneyType']) : '').$c['valueMinor'];
        }

        return $out;
    }

    /**
     * The counters as ZIMRA wants them listed and signed: no zeros, in a fixed order.
     *
     * @param  list<array{type: string, currency: string, taxPercent: float|int|null, taxID: int|null, moneyType: string|null, valueMinor: int}>  $counters
     * @return list<array{type: string, currency: string, taxPercent: float|int|null, taxID: int|null, moneyType: string|null, valueMinor: int}>
     */
    public static function sortedCounters(array $counters): array
    {
        $counters = array_values(array_filter($counters, fn (array $c): bool => $c['valueMinor'] !== 0));

        usort($counters, fn (array $a, array $b): int => [self::COUNTER_ORDER[$a['type']] ?? 99, $a['currency'], $a['taxID'] ?? -1, self::MONEY_ORDER[$a['moneyType'] ?? ''] ?? 0]
            <=> [self::COUNTER_ORDER[$b['type']] ?? 99, $b['currency'], $b['taxID'] ?? -1, self::MONEY_ORDER[$b['moneyType'] ?? ''] ?? 0]);

        return $counters;
    }

    public static function hash(string $canonical): string
    {
        return base64_encode(hash('sha256', $canonical, true));
    }

    /** ECDSA P-256 over SHA-256, DER encoded, base64. */
    public static function sign(string $canonical, string $privateKeyPem): string
    {
        $key = openssl_pkey_get_private($privateKeyPem);

        if ($key === false || ! openssl_sign($canonical, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign with the device key.');
        }

        return base64_encode($signature);
    }

    public static function verify(string $canonical, string $signatureBase64, string $publicKeyPem): bool
    {
        $key = openssl_pkey_get_public($publicKeyPem);

        return $key !== false && openssl_verify($canonical, (string) base64_decode($signatureBase64, true), $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /** The first 16 hex characters of the MD5 of the signature bytes. */
    public static function verificationCode(string $signatureBase64): string
    {
        return substr(md5((string) base64_decode($signatureBase64, true)), 0, 16);
    }

    /** What the receipt's QR code holds, which is also the address that checks it on ZIMRA's site. */
    public static function qrData(string $qrUrl, int $deviceId, string $receiptDate, int $globalNo, string $signatureBase64): string
    {
        return rtrim($qrUrl, '/').'/'.sprintf('%010d', $deviceId).date('dmY', (int) strtotime($receiptDate)).sprintf('%010d', $globalNo).self::verificationCode($signatureBase64);
    }

    /** 1234.5 → "1234.50" style is not needed here: ZIMRA percentages are always written with two decimals. */
    public static function percent(float|int|null $percent): string
    {
        return $percent === null ? '' : number_format((float) $percent, 2, '.', '');
    }
}
