<?php

namespace App\Services\Zimra;

use Illuminate\Support\Facades\Cache;

/**
 * A stand-in for ZIMRA's gateway, for development and tests only: it issues certificates, keeps a fiscal day and
 * checks receipt signatures, sequences and totals the way the real one does, so the whole flow can be tried
 * without a ZIMRA test device. It answers in-process (no network) when a device's environment is "simulator".
 */
class ZimraSimulator
{
    /**
     * @param  array<string, mixed>  $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function handle(string $method, string $path, array $body): array
    {
        if (! config('zimra.simulator')) {
            return [404, ['title' => 'The ZIMRA simulator is switched off here.']];
        }

        if (! preg_match('#/(Public|Device)/v1/(\d+)/(\w+)#', $path, $m)) {
            return [404, ['title' => 'Unknown address.']];
        }

        [, , $id, $op] = $m;
        $state = Cache::get("zimra-sim:{$id}") ?? $this->fresh();
        $result = match ($op) {
            'RegisterDevice' => $this->register((int) $id, $body, $state),
            'GetConfig' => [200, $this->config($state)],
            'GetStatus' => [200, $this->status($state)],
            'OpenDay' => $this->openDay($body, $state),
            'SubmitReceipt' => $this->submit((int) $id, (array) ($body['receipt'] ?? []), $state),
            'CloseDay' => $this->closeDay((int) $id, $body, $state),
            default => [404, ['title' => "Unknown operation {$op}."]],
        };
        Cache::put("zimra-sim:{$id}", $state, now()->addDays(30));

        return $result;
    }

    public function forget(int $deviceId): void
    {
        Cache::forget("zimra-sim:{$deviceId}");
    }

    /** @return array<string, mixed> */
    private function fresh(): array
    {
        return ['publicKey' => null, 'status' => 'FiscalDayClosed', 'dayNo' => 0, 'counter' => 0, 'global' => 0, 'lastHash' => null, 'lastDate' => null, 'opened' => null, 'counters' => [], 'red' => 0, 'closeError' => null, 'lastGlobal' => null];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $state
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function register(int $id, array $body, array &$state): array
    {
        $key = (string) ($body['activationKey'] ?? '');

        if (strlen($key) !== 8) {
            return [422, ['title' => 'Device not found or not active', 'errorCode' => 'DEV01']];
        }

        $csr = openssl_csr_get_subject((string) ($body['certificateRequest'] ?? ''));
        $cn = is_array($csr) ? (string) ($csr['CN'] ?? '') : '';

        if (! preg_match('/^ZIMRA-.+-'.sprintf('%010d', $id).'$/', $cn)) {
            return [400, ['title' => 'The certificate request has the wrong subject.', 'errors' => ['certificateRequest' => [$cn]]]];
        }

        [$caCert, $caKey] = $this->authority();
        $cert = openssl_csr_sign((string) $body['certificateRequest'], $caCert, $caKey, 365, ['digest_alg' => 'sha256']);
        openssl_x509_export($cert, $pem);
        $state['publicKey'] = openssl_pkey_get_details(openssl_pkey_get_public($pem))['key'];

        return [200, ['operationID' => 'sim', 'certificate' => $pem]];
    }

    /** @return array{0: mixed, 1: mixed} */
    private function authority(): array
    {
        $cached = Cache::get('zimra-sim:ca');

        if ($cached === null) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $csr = openssl_csr_new(['commonName' => 'Cashbook ZIMRA Simulator CA'], $key, ['digest_alg' => 'sha256']);
            $cert = openssl_csr_sign($csr, null, $key, 3650, ['digest_alg' => 'sha256']);
            openssl_x509_export($cert, $certPem);
            openssl_pkey_export($key, $keyPem);
            Cache::forever('zimra-sim:ca', [$certPem, $keyPem]);
            $cached = [$certPem, $keyPem];
        }

        return [$cached[0], $cached[1]];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function config(array $state): array
    {
        return [
            'operationID' => 'sim', 'taxPayerName' => 'Simulated Taxpayer (Pvt) Ltd', 'taxPayerTIN' => '1000000000', 'vatNumber' => '100000000',
            'deviceSerialNo' => 'SIM', 'deviceBranchName' => 'Head Office', 'deviceOperatingMode' => 'Online', 'taxPayerDayMaxHrs' => 24,
            'deviceBranchAddress' => ['province' => 'Harare', 'city' => 'Harare', 'street' => 'Samora Machel Ave', 'houseNo' => '1', 'district' => ''],
            'applicableTaxes' => [
                ['taxID' => 1, 'taxName' => 'Exempt', 'taxPercent' => null, 'validFrom' => '2020-01-01T00:00:00'],
                ['taxID' => 2, 'taxName' => 'Zero rated 0%', 'taxPercent' => 0, 'validFrom' => '2020-01-01T00:00:00'],
                ['taxID' => 3, 'taxName' => 'Standard rated 15%', 'taxPercent' => 15, 'validFrom' => '2020-01-01T00:00:00'],
            ],
            'certificateValidTill' => now()->addYear()->format('Y-m-d\TH:i:s'), 'qrUrl' => 'https://fdmstest.zimra.co.zw', 'taxpayerDayEndNotificationHrs' => 2,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function status(array $state): array
    {
        return ['operationID' => 'sim', 'fiscalDayStatus' => $state['status'], 'fiscalDayNo' => $state['dayNo'] ?: null, 'lastFiscalDayNo' => $state['dayNo'] ?: null,
            'lastReceiptGlobalNo' => $state['lastGlobal'], 'fiscalDayClosingErrorCode' => $state['closeError']];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $state
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function openDay(array $body, array &$state): array
    {
        if ($state['status'] !== 'FiscalDayClosed') {
            return [422, ['title' => 'A fiscal day is already open.', 'errorCode' => 'FDC01']];
        }

        $state = array_merge($state, ['status' => 'FiscalDayOpened', 'dayNo' => $state['dayNo'] + 1, 'counter' => 0, 'lastHash' => null, 'counters' => [], 'red' => 0, 'closeError' => null, 'opened' => $body['fiscalDayOpened'] ?? null]);

        return [200, ['operationID' => 'sim', 'fiscalDayNo' => $state['dayNo']]];
    }

    /**
     * @param  array<string, mixed>  $r
     * @param  array<string, mixed>  $state
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function submit(int $id, array $r, array &$state): array
    {
        if (! in_array($state['status'], ['FiscalDayOpened', 'FiscalDayCloseFailed'], true)) {
            return [422, ['title' => 'No fiscal day is open.', 'errorCode' => 'FDC02']];
        }

        $errors = [];
        $red = fn (string $code, string $text) => $errors[] = ['validationErrorCode' => $code, 'validationErrorColor' => 'Red', 'validationErrorDescription' => $text];
        $taxes = array_map(fn (array $t): array => ['taxCode' => $t['taxCode'] ?? null, 'taxPercent' => $t['taxPercent'] ?? null, 'taxID' => $t['taxID'], 'taxAmount' => $this->cents($t['taxAmount']), 'salesAmountWithTax' => $this->cents($t['salesAmountWithTax'])], (array) ($r['receiptTaxes'] ?? []));
        $total = $this->cents($r['receiptTotal'] ?? 0);
        $type = (string) ($r['receiptType'] ?? '');
        $isCredit = $type === 'CreditNote';

        if ((int) ($r['receiptCounter'] ?? 0) !== $state['counter'] + 1) {
            $red('RCPT011', 'The receipt counter is not the next one in the day.');
        }

        if ((int) ($r['receiptGlobalNo'] ?? 0) !== $state['global'] + 1) {
            $red('RCPT012', 'The receipt global number is not the next one.');
        }

        if ($state['lastDate'] !== null && strcmp((string) $r['receiptDate'], $state['lastDate']) <= 0) {
            $red('RCPT030', 'The receipt date is not after the previous receipt.');
        }

        $canonical = Signing::receiptString($id, $type, (string) $r['receiptCurrency'], (int) $r['receiptGlobalNo'], (string) $r['receiptDate'], $total, $taxes, $state['lastHash']);
        $sig = (array) ($r['receiptDeviceSignature'] ?? []);

        if (($sig['hash'] ?? null) !== Signing::hash($canonical) || ! Signing::verify($canonical, (string) ($sig['signature'] ?? ''), (string) $state['publicKey'])) {
            $red('RCPT010', 'The receipt signature is not valid.');
        }

        $lineSum = array_sum(array_map(fn (array $l): int => $this->cents($l['receiptLineTotal']), (array) ($r['receiptLines'] ?? [])));
        $paid = array_sum(array_map(fn (array $p): int => $this->cents($p['paymentAmount']), (array) ($r['receiptPayments'] ?? [])));
        $withTax = array_sum(array_column($taxes, 'salesAmountWithTax'));

        if ($isCredit ? $total > 0 : $total < 0) {
            $red('RCPT020', 'The receipt total has the wrong sign for this receipt type.');
        }

        if ($withTax !== $total || $paid !== $total) {
            $red('RCPT021', 'The totals, taxes and payments do not agree.');
        }

        if (! $isCredit && ! ($r['receiptLinesTaxInclusive'] ?? false) && $lineSum + array_sum(array_column($taxes, 'taxAmount')) !== $total) {
            $red('RCPT020', 'The lines and tax do not add up to the total.');
        }

        // The device's own counters, kept like the real thing keeps them.
        $state['global']++;
        $state['counter']++;
        $state['lastGlobal'] = $state['global'];
        $state['lastHash'] = Signing::hash($canonical);
        $state['lastDate'] = $r['receiptDate'];

        if ($errors !== []) {
            $state['red']++;
        }

        $state['received'][] = ['type' => $type, 'currency' => $r['receiptCurrency'], 'taxes' => $taxes, 'payments' => array_map(fn (array $p): array => ['type' => $p['moneyTypeCode'], 'value' => $this->cents($p['paymentAmount'])], (array) $r['receiptPayments'])];

        return [200, ['operationID' => 'sim', 'receiptID' => 1000 + $state['global'], 'serverDate' => now()->format('Y-m-d\TH:i:s'), 'validationErrors' => $errors === [] ? null : $errors]];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $state
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function closeDay(int $id, array $body, array &$state): array
    {
        if (! in_array($state['status'], ['FiscalDayOpened', 'FiscalDayCloseFailed'], true)) {
            return [422, ['title' => 'No fiscal day is open.', 'errorCode' => 'FDC02']];
        }

        $counters = array_map(fn (array $c): array => [
            'type' => $c['fiscalCounterType'], 'currency' => $c['fiscalCounterCurrency'], 'taxPercent' => $c['fiscalCounterTaxPercent'] ?? null,
            'taxID' => $c['fiscalCounterTaxID'] ?? null, 'moneyType' => $c['fiscalCounterMoneyType'] ?? null, 'valueMinor' => $this->cents($c['fiscalCounterValue']),
        ], (array) ($body['fiscalDayCounters'] ?? []));
        $date = substr((string) $state['opened'], 0, 10);
        $canonical = Signing::fiscalDayString($id, (int) $body['fiscalDayNo'], $date, $counters);
        $sig = (array) ($body['fiscalDayDeviceSignature'] ?? []);
        $error = null;

        if ($state['red'] > 0) {
            $error = 'ReceiptsWithValidationErrors';
        } elseif (! Signing::verify($canonical, (string) ($sig['signature'] ?? ''), (string) $state['publicKey'])) {
            $error = 'BadCertificateSignature';
        } elseif ((int) ($body['receiptCounter'] ?? -1) !== $state['counter']) {
            $error = 'MissingReceipts';
        } elseif ($this->expectedCounters($state) !== $this->keyed($counters)) {
            $error = 'CountersMismatch';
        }

        $state['status'] = $error === null ? 'FiscalDayClosed' : 'FiscalDayCloseFailed';
        $state['closeError'] = $error;

        return [200, ['operationID' => 'sim']];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, int>
     */
    private function expectedCounters(array $state): array
    {
        $out = [];

        foreach ((array) ($state['received'] ?? []) as $r) {
            $credit = $r['type'] === 'CreditNote';

            foreach ($r['taxes'] as $t) {
                $out[($credit ? 'CreditNoteByTax' : 'SaleByTax').'|'.$r['currency'].'|'.$t['taxID'].'|'] = ($out[($credit ? 'CreditNoteByTax' : 'SaleByTax').'|'.$r['currency'].'|'.$t['taxID'].'|'] ?? 0) + $t['salesAmountWithTax'];
                $k = ($credit ? 'CreditNoteTaxByTax' : 'SaleTaxByTax').'|'.$r['currency'].'|'.$t['taxID'].'|';
                $out[$k] = ($out[$k] ?? 0) + $t['taxAmount'];
            }

            foreach ($r['payments'] as $p) {
                $k = 'BalanceByMoneyType|'.$r['currency'].'||'.$p['type'];
                $out[$k] = ($out[$k] ?? 0) + $p['value'];
            }
        }

        $out = array_filter($out, fn (int $v): bool => $v !== 0);
        ksort($out);

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $counters
     * @return array<string, int>
     */
    private function keyed(array $counters): array
    {
        $out = [];

        foreach ($counters as $c) {
            $out[$c['type'].'|'.$c['currency'].'|'.($c['taxID'] ?? '').'|'.($c['moneyType'] ?? '')] = $c['valueMinor'];
        }

        ksort($out);

        return $out;
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
