<?php

use App\Services\Zimra\Signing;

function zimraVectors(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/zimra-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
}

test('receipt strings, hashes and signatures match ZIMRAs published vectors', function () {
    $vectors = zimraVectors();

    foreach ($vectors['receipts'] as $v) {
        $r = $v['receipt'];
        $taxes = array_map(fn (array $t): array => [
            'taxCode' => $t['taxCode'], 'taxPercent' => $t['taxPercent'], 'taxID' => $t['taxID'],
            'taxAmount' => (int) round($t['taxAmount'] * 100), 'salesAmountWithTax' => (int) round($t['salesAmountWithTax'] * 100),
        ], $r['receiptTaxes']);

        $canonical = Signing::receiptString($v['deviceId'], $r['receiptType'], $r['receiptCurrency'], $r['receiptGlobalNo'], $r['receiptDate'], (int) round($r['receiptTotal'] * 100), $taxes, $v['previousReceiptHash']);

        expect($canonical)->toBe($v['canonical'], $v['name'])
            ->and(Signing::hash($canonical))->toBe($v['hash'], $v['name'])
            ->and(Signing::verify($canonical, Signing::sign($canonical, $vectors['privateKeyPem']), $vectors['publicKeyPem']))->toBeTrue()
            ->and(Signing::verify($canonical, $v['signature'], $vectors['publicKeyPem']))->toBeTrue($v['name']);
    }
});

test('the fiscal day string matches ZIMRAs published vectors', function () {
    $vectors = zimraVectors();

    foreach ($vectors['fiscalDays'] as $v) {
        $counters = array_map(fn (array $c): array => [
            'type' => $c['fiscalCounterType'], 'currency' => $c['fiscalCounterCurrency'], 'taxPercent' => $c['fiscalCounterTaxPercent'] ?? null,
            'taxID' => $c['fiscalCounterTaxID'] ?? null, 'moneyType' => $c['fiscalCounterMoneyType'] ?? null, 'valueMinor' => (int) round($c['fiscalCounterValue'] * 100),
        ], $v['counters']);

        $canonical = Signing::fiscalDayString($v['deviceId'], $v['fiscalDayNo'], $v['fiscalDayDate'], $counters);

        expect($canonical)->toBe($v['canonical'], $v['name'])->and(Signing::hash($canonical))->toBe($v['hash'], $v['name']);
    }
});

test('the QR address and verification code match ZIMRAs published vectors', function () {
    foreach (zimraVectors()['qr'] as $v) {
        expect(Signing::qrData($v['qrUrl'], $v['deviceId'], $v['receiptDate'], $v['receiptGlobalNo'], $v['deviceSignatureBase64']))->toBe($v['expected']);
    }
});
