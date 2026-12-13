<?php

namespace App\Services\Zimra;

use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Models\ZimraDevice;
use App\Models\ZimraReceipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fiscalising invoices with ZIMRA, in software: the business registers its own device, every invoice is signed with
 * the device key and sent to ZIMRA, and a fiscal day is opened before and closed after the day's receipts.
 *
 * Receipts are numbered, chained and signed inside one lock, saved as "pending", and only then sent, strictly in
 * order, so a dropped connection never leaves a gap or a broken chain. Whatever could not be sent is retried.
 */
class ZimraService
{

    public function device(Business $business): ZimraDevice
    {
        return ZimraDevice::query()->forBusiness($business)->first() ?? ZimraDevice::create([
            'business_id' => $business->id, 'environment' => config('zimra.simulator') ? 'simulator' : 'test',
            'model_name' => config('zimra.model_name'), 'model_version' => config('zimra.model_version'),
        ])->refresh();
    }

    /** Registers the device with ZIMRA: makes a key and certificate request, sends them with the activation key, and keeps the certificate. */
    public function register(Business $business, ZimraDevice $device): ZimraDevice
    {
        foreach (['device_id' => 'device ID', 'serial_no' => 'serial number', 'activation_key' => 'activation key'] as $field => $label) {
            if ($device->{$field} === null || $device->{$field} === '') {
                throw new BusinessRuleException('zimra_missing', "Enter the device {$label} ZIMRA gave you first.");
            }
        }

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $csr = $key === false ? false : openssl_csr_new(['commonName' => sprintf('ZIMRA-%s-%010d', $device->serial_no, $device->device_id)], $key, ['digest_alg' => 'sha256']);

        if ($key === false || $csr === false) {
            throw new BusinessRuleException('zimra_keys', 'This server could not make a device key.');
        }

        openssl_csr_export($csr, $csrPem);
        openssl_pkey_export($key, $keyPem);

        $certificate = $this->client($device)->registerDevice($csrPem, (string) $device->activation_key);
        $parsed = openssl_x509_parse($certificate);

        $device->forceFill([
            'private_key' => $keyPem, 'certificate' => $certificate, 'activation_key' => null, 'status' => 'registered', 'last_error' => null,
            'certificate_valid_till' => isset($parsed['validTo_time_t']) ? Carbon::createFromTimestamp($parsed['validTo_time_t']) : null,
        ])->save();

        return $this->sync($business, $device);
    }

    /** Pulls the taxpayer details, tax table and fiscal day state from ZIMRA. */
    public function sync(Business $business, ZimraDevice $device): ZimraDevice
    {
        $client = $this->client($device);
        $c = $client->getConfig();

        $device->forceFill([
            'config' => [
                'taxpayer_name' => $c['taxPayerName'] ?? null, 'tin' => $c['taxPayerTIN'] ?? null, 'vat_number' => $c['vatNumber'] ?? null,
                'branch_name' => $c['deviceBranchName'] ?? null, 'branch_address' => $c['deviceBranchAddress'] ?? null,
                'operating_mode' => $c['deviceOperatingMode'] ?? null, 'day_max_hours' => (int) ($c['taxPayerDayMaxHrs'] ?? 24),
                'taxes' => array_values(array_map(fn (array $t): array => ['id' => (int) $t['taxID'], 'name' => (string) ($t['taxName'] ?? ''), 'percent' => $t['taxPercent'] ?? null, 'valid_till' => $t['validTill'] ?? null], (array) ($c['applicableTaxes'] ?? []))),
            ],
            'qr_url' => $c['qrUrl'] ?? $device->qr_url, 'config_synced_at' => now(),
            'certificate_valid_till' => isset($c['certificateValidTill']) ? Carbon::parse($c['certificateValidTill']) : $device->certificate_valid_till,
        ]);

        $s = $client->getStatus();
        $device->fiscal_day_status = (string) ($s['fiscalDayStatus'] ?? $device->fiscal_day_status);
        $device->last_global_no = max($device->last_global_no, (int) ($s['lastReceiptGlobalNo'] ?? 0));

        if ($device->fiscal_day_status === 'FiscalDayClosed') {
            $this->resetDay($device);
        }

        $device->last_error = null;
        $device->save();

        return $device;
    }

    public function openDay(Business $business, ZimraDevice $device): ZimraDevice
    {
        return $this->locked($device, function (ZimraDevice $d) use ($business): ZimraDevice {
            $this->requireRegistered($d);

            if ($d->dayIsOpen()) {
                return $d;
            }

            $this->sync($business, $d);
            $now = Carbon::now($business->timezone ?: 'UTC');
            $r = $this->client($d)->openDay($now->format('Y-m-d\TH:i:s'));

            $d->forceFill([
                'fiscal_day_no' => (int) $r['fiscalDayNo'], 'fiscal_day_status' => 'FiscalDayOpened', 'fiscal_day_opened_at' => $now,
                'fiscal_day_date' => $now->toDateString(), 'receipt_counter' => 0, 'last_hash' => null, 'day_counters' => [], 'last_error' => null,
            ])->save();

            return $d;
        });
    }

    /** Sends what is waiting, then closes the fiscal day with the day's totals, signed by the device. */
    public function closeDay(Business $business, ZimraDevice $device): ZimraDevice
    {
        $this->flush($business, $device);

        return $this->locked($device, function (ZimraDevice $d): ZimraDevice {
            $this->requireRegistered($d);

            if (! $d->dayIsOpen()) {
                throw new BusinessRuleException('zimra_no_day', 'There is no open fiscal day to close.');
            }

            $waiting = ZimraReceipt::query()->where('business_id', $d->business_id)->where('fiscal_day_no', $d->fiscal_day_no)->where('status', '!=', 'submitted')->count();

            if ($waiting > 0) {
                throw new BusinessRuleException('zimra_waiting', 'Some receipts have not reached ZIMRA yet or were refused by it. Fix those before closing the day.');
            }

            $counters = Signing::sortedCounters(array_values((array) $d->day_counters));
            $string = Signing::fiscalDayString((int) $d->device_id, (int) $d->fiscal_day_no, (string) $d->fiscal_day_date, $counters);
            $client = $this->client($d);

            $client->closeDay((int) $d->fiscal_day_no, array_map(fn (array $c): array => array_filter([
                'fiscalCounterType' => $c['type'], 'fiscalCounterCurrency' => $c['currency'], 'fiscalCounterTaxPercent' => $c['taxPercent'],
                'fiscalCounterTaxID' => $c['taxID'], 'fiscalCounterMoneyType' => $c['moneyType'], 'fiscalCounterValue' => $c['valueMinor'] / 100,
            ], fn (mixed $v): bool => $v !== null), $counters), ['hash' => Signing::hash($string), 'signature' => Signing::sign($string, (string) $d->private_key)], (int) $d->receipt_counter);

            // ZIMRA checks the day after answering, so ask until it has decided.
            $status = [];

            for ($i = 0; $i < 12; $i++) {
                $status = $client->getStatus();

                if (in_array($status['fiscalDayStatus'] ?? '', ['FiscalDayClosed', 'FiscalDayCloseFailed'], true)) {
                    break;
                }

                $d->environment === 'simulator' || usleep(1_000_000);
            }

            $d->fiscal_day_status = (string) ($status['fiscalDayStatus'] ?? 'FiscalDayCloseInitiated');

            if ($d->fiscal_day_status === 'FiscalDayClosed') {
                $this->resetDay($d);
                $d->last_error = null;
            } else {
                $d->last_error = $d->fiscal_day_status === 'FiscalDayCloseFailed' ? 'ZIMRA could not close the day: '.($status['fiscalDayClosingErrorCode'] ?? 'unknown reason').'.' : 'ZIMRA has not finished closing the day yet. Check again shortly.';
            }

            $d->save();

            return $d;
        });
    }

    /** Fiscalises an invoice when the business has chosen automatic mode. Never throws: a failure is kept and retried. */
    public function auto(Business $business, SalesDocument $document): void
    {
        try {
            $device = $this->device($business);

            if ($device->mode === 'auto' && $device->isRegistered() && $this->wantsReceipt($document)) {
                $this->fiscalise($business, $document);
            }
        } catch (Throwable $e) {
            $this->remember($business, $e);
        }
    }

    /** Signs an invoice and sends it to ZIMRA. */
    public function fiscalise(Business $business, SalesDocument $document): ZimraReceipt
    {
        $receipt = $this->issue($business, $document, 'invoice');
        $this->flush($business, $this->device($business));

        return $receipt->fresh() ?? $receipt;
    }

    /** A cancelled invoice that ZIMRA knows about gets a credit note, so ZIMRA's books match. Never throws. */
    public function cancelled(Business $business, SalesDocument $document): void
    {
        try {
            $device = $this->device($business);

            if ($device->isRegistered() && $this->hasReceipt($document, 'invoice') && ! $this->hasReceipt($document, 'credit_note')) {
                $this->issue($business, $document, 'credit_note');
                $this->flush($business, $device);
            }
        } catch (Throwable $e) {
            $this->remember($business, $e);
        }
    }

    /** What the scheduler does for every device: send what is waiting, catch up on invoices, and close days that are due. */
    public function maintain(ZimraDevice $device): void
    {
        $business = Business::query()->find($device->business_id);

        if ($business === null || ! $device->isRegistered()) {
            return;
        }

        try {
            $this->flush($business, $device);

            if ($device->mode === 'auto') {
                SalesDocument::query()->forBusiness($business)->where('kind', 'invoice')->where('status', 'open')->where('created_at', '>=', now()->subDays(7))
                    ->orderBy('id')->get()->filter(fn (SalesDocument $d): bool => $this->wantsReceipt($d))->each(fn (SalesDocument $d) => $this->issue($business, $d, 'invoice'));
            }

            SalesDocument::query()->forBusiness($business)->where('kind', 'invoice')->where('status', 'void')->orderBy('id')->get()
                ->filter(fn (SalesDocument $d): bool => $this->hasReceipt($d, 'invoice') && ! $this->hasReceipt($d, 'credit_note'))->each(fn (SalesDocument $d) => $this->issue($business, $d, 'credit_note'));

            $this->flush($business, $device);
            $device->refresh();

            if ($device->auto_close_day && $this->dayIsDue($business, $device)) {
                $this->closeDay($business, $device);
            }
        } catch (Throwable $e) {
            $this->remember($business, $e);
        }
    }

    public function hasReceipt(SalesDocument $document, string $type): bool
    {
        return ZimraReceipt::query()->where('sales_document_id', $document->id)->where('type', $type)->where('status', '!=', 'rejected')->exists();
    }

    /** Invoices that ZIMRA has been told about cannot be edited any more. */
    public function isLocked(SalesDocument $document): bool
    {
        return $document->kind === 'invoice' && $this->hasReceipt($document, 'invoice');
    }

    private function wantsReceipt(SalesDocument $document): bool
    {
        return $document->kind === 'invoice' && $document->status === 'open' && ! $this->hasReceipt($document, 'invoice');
    }

    private function dayIsDue(Business $business, ZimraDevice $device): bool
    {
        if (! $device->dayIsOpen()) {
            return false;
        }

        $now = Carbon::now($business->timezone ?: 'UTC');
        $limit = max(1, (int) ($device->config['day_max_hours'] ?? 24)) - 1;

        return (string) $device->fiscal_day_date < $now->toDateString()
            || $now->format('H:i') >= $device->close_time
            || ($device->fiscal_day_opened_at !== null && $device->fiscal_day_opened_at->diffInHours(now()) >= $limit);
    }

    /** Numbers, chains, signs and saves one receipt. Nothing is sent to ZIMRA from here except opening the day. */
    private function issue(Business $business, SalesDocument $document, string $type): ZimraReceipt
    {
        return $this->locked($this->device($business), function (ZimraDevice $d) use ($business, $document, $type): ZimraReceipt {
            $this->requireRegistered($d);

            if ($this->hasReceipt($document, $type)) {
                throw new BusinessRuleException('zimra_done', $type === 'invoice' ? 'This invoice has already been sent to ZIMRA.' : 'This invoice already has its credit note.');
            }

            $original = null;

            if ($type === 'credit_note') {
                $original = ZimraReceipt::query()->where('sales_document_id', $document->id)->where('type', 'invoice')->where('status', 'submitted')->first()
                    ?? throw new BusinessRuleException('zimra_waiting', 'The invoice has not reached ZIMRA yet, so it cannot be credited yet.');
            }

            $this->ensureDayOpen($business, $d);

            $tz = $business->timezone ?: 'UTC';
            $now = Carbon::now($tz);
            $last = ZimraReceipt::query()->where('business_id', $business->id)->orderByDesc('receipt_global_no')->value('receipt_date');

            if ($last !== null && $now->format('Y-m-d\TH:i:s') <= $last) {
                $now = Carbon::parse($last, $tz)->addSecond();
            }

            $sign = $type === 'credit_note' ? -1 : 1;
            $date = $now->format('Y-m-d\TH:i:s');
            $counter = $d->receipt_counter + 1;
            $global = $d->last_global_no + 1;
            $hs = $d->default_hs_code ?: (string) config('zimra.default_hs_code');

            // A credit note repeats what ZIMRA was told on the invoice (currency, lines, taxes), with the signs turned
            // round, even if the invoice was changed since. Otherwise build from the invoice: its own currency, and the
            // tax of each line mapped to the device's ZIMRA tax table.
            $fromOriginal = $original !== null && is_array($original->payload['receiptLines'] ?? null);
            [$currency, $inclusive, $lines, $taxes] = $fromOriginal ? $this->reversed($original) : $this->receiptBody($d, $document, $hs);

            if ($sign < 0 && ! $fromOriginal) {
                $lines = array_map(fn (array $l): array => ['receiptLinePrice' => -$l['receiptLinePrice'], 'receiptLineTotal' => -$l['receiptLineTotal']] + $l, $lines);
                $taxes = array_map(fn (array $t): array => ['taxAmount' => -$t['taxAmount'], 'salesAmountWithTax' => -$t['salesAmountWithTax']] + $t, $taxes);
            }

            $this->assertCurrencyAllowed($d, $currency);
            $total = $sign * $document->total_minor;
            $original !== null && $total = -abs((int) $original->total_minor);
            $taxes = array_map(fn (array $t): array => $t + ['taxCode' => null], $taxes);
            $canonical = Signing::receiptString((int) $d->device_id, $type === 'invoice' ? 'FiscalInvoice' : 'CreditNote', $currency, $global, $date, $total, $taxes, $d->last_hash);
            $signature = Signing::sign($canonical, (string) $d->private_key);

            $payload = [
                'receiptType' => $type === 'invoice' ? 'FiscalInvoice' : 'CreditNote', 'receiptCurrency' => $currency, 'receiptCounter' => $counter, 'receiptGlobalNo' => $global,
                'invoiceNo' => Str::limit(($type === 'invoice' ? '' : 'CN-').$document->number(), 50, ''), 'buyerData' => null, 'receiptNotes' => null, 'receiptDate' => $date,
                'creditDebitNote' => $original === null ? null : ['receiptID' => (int) $original->fdms_receipt_id, 'deviceID' => (int) $d->device_id, 'receiptGlobalNo' => (int) $original->receipt_global_no, 'fiscalDayNo' => (int) $original->fiscal_day_no],
                'receiptLinesTaxInclusive' => $inclusive, 'receiptLines' => $lines,
                'receiptTaxes' => array_map(fn (array $t): array => ['taxCode' => $t['taxCode'], 'taxPercent' => $t['taxPercent'], 'taxID' => $t['taxID'], 'taxAmount' => $t['taxAmount'] / 100, 'salesAmountWithTax' => $t['salesAmountWithTax'] / 100], $taxes),
                'receiptPayments' => [['moneyTypeCode' => 'Credit', 'paymentAmount' => $total / 100]],
                'receiptTotal' => $total / 100, 'receiptDeviceSignature' => ['hash' => Signing::hash($canonical), 'signature' => $signature],
            ];

            $receipt = ZimraReceipt::create([
                'business_id' => $business->id, 'sales_document_id' => $document->id, 'type' => $type, 'fiscal_day_no' => $d->fiscal_day_no, 'receipt_counter' => $counter,
                'receipt_global_no' => $global, 'receipt_date' => $date, 'currency' => $currency, 'total_minor' => $total, 'payload' => $payload,
                'hash' => Signing::hash($canonical), 'signature' => $signature, 'verification_code' => strtoupper(Signing::verificationCode($signature)),
                'qr_data' => Signing::qrData((string) $d->qr_url, (int) $d->device_id, $date, $global, $signature),
            ]);

            $counters = (array) $d->day_counters;

            foreach ($taxes as $t) {
                $tax = ['id' => $t['taxID'], 'percent' => $t['taxPercent']];
                $this->count($counters, $type === 'invoice' ? 'SaleByTax' : 'CreditNoteByTax', $currency, $tax, $t['salesAmountWithTax']);
                $this->count($counters, $type === 'invoice' ? 'SaleTaxByTax' : 'CreditNoteTaxByTax', $currency, $tax, $t['taxAmount']);
            }

            $this->count($counters, 'BalanceByMoneyType', $currency, null, $total, 'Credit');

            $d->forceFill(['receipt_counter' => $counter, 'last_global_no' => $global, 'last_hash' => Signing::hash($canonical), 'day_counters' => $counters])->save();

            return $receipt;
        });
    }

    /** Sends pending receipts in order, stopping at the first that could not get through. */
    public function flush(Business $business, ZimraDevice $device): void
    {
        $lock = Cache::lock("zimra-send:{$device->id}", 120);

        if (! $lock->get()) {
            return;
        }

        try {
            $client = $this->client($device);

            foreach (ZimraReceipt::query()->where('business_id', $business->id)->where('status', 'pending')->orderBy('receipt_global_no')->get() as $receipt) {
                $receipt->attempts++;

                try {
                    $r = $client->submitReceipt($receipt->payload);
                } catch (FdmsException $e) {
                    $receipt->forceFill($e->retryable ? ['last_error' => $e->getMessage()] : ['status' => 'rejected', 'last_error' => $e->getMessage()])->save();
                    $device->forceFill(['last_error' => $e->getMessage()])->save();

                    break;
                }

                $errors = $r['validationErrors'] ?? null;
                $bad = collect((array) $errors)->contains(fn (array $e): bool => ($e['validationErrorColor'] ?? '') === 'Red');
                $receipt->forceFill([
                    'status' => $bad ? 'rejected' : 'submitted', 'fdms_receipt_id' => $r['receiptID'] ?? null, 'submitted_at' => now(), 'last_error' => null,
                    'validation_errors' => $errors === null ? null : array_map(fn (array $e): array => ['code' => $e['validationErrorCode'] ?? '', 'color' => $e['validationErrorColor'] ?? '', 'text' => $e['validationErrorDescription'] ?? ''], $errors),
                ])->save();
                $device->forceFill(['last_error' => $bad ? 'ZIMRA flagged a receipt with a serious problem. Open it to see what.' : null])->save();
            }
        } finally {
            $lock->release();
        }
    }

    /** Opens a day when none is open, and replaces one that has run longer than ZIMRA allows. */
    private function ensureDayOpen(Business $business, ZimraDevice $d): void
    {
        $max = max(1, (int) ($d->config['day_max_hours'] ?? 24));

        if ($d->dayIsOpen() && $d->fiscal_day_opened_at !== null && $d->fiscal_day_opened_at->diffInHours(now()) >= $max) {
            $this->closeDayInline($business, $d);
        }

        if (! $d->dayIsOpen()) {
            $now = Carbon::now($business->timezone ?: 'UTC');
            $this->sync($business, $d);
            $r = $this->client($d)->openDay($now->format('Y-m-d\TH:i:s'));
            $d->forceFill([
                'fiscal_day_no' => (int) $r['fiscalDayNo'], 'fiscal_day_status' => 'FiscalDayOpened', 'fiscal_day_opened_at' => $now,
                'fiscal_day_date' => $now->toDateString(), 'receipt_counter' => 0, 'last_hash' => null, 'day_counters' => [], 'last_error' => null,
            ])->save();
        }
    }

    private function closeDayInline(Business $business, ZimraDevice $d): void
    {
        $this->closeDay($business, $d);
        $d->refresh();
    }

    /**
     * The invoice's own currency, its lines and its taxes per ZIMRA tax (amounts in cents, positive).
     *
     * @return array{0: string, 1: bool, 2: list<array<string, mixed>>, 3: list<array{taxPercent: float|null, taxID: int, taxAmount: int, salesAmountWithTax: int}>}
     */
    private function receiptBody(ZimraDevice $d, SalesDocument $document, string $hs): array
    {
        $currency = strtoupper($document->currency);
        $perLine = $document->hasLineTax();
        $inclusive = $perLine && $document->prices_include_tax;
        $codes = $perLine ? TaxCode::query()->where('business_id', $document->business_id)->get()->keyBy('ulid') : collect();
        $single = $perLine ? null : $this->taxFor($d, $document->tax_rate_bps, $document->tax_rate_bps > 0 ? 'output' : null, null);
        $lines = [];
        $taxes = [];

        foreach (array_values($document->items) as $i => $item) {
            $tax = $single ?? $this->taxFor($d, (int) ($item['tax_rate_bps'] ?? 0), $item['tax_kind'] ?? null, $codes->get((string) ($item['tax_code_id'] ?? ''))?->zimra_tax_id);
            $lines[] = [
                'receiptLineType' => 'Sale', 'receiptLineNo' => $i + 1, 'receiptLineHSCode' => $hs, 'receiptLineName' => Str::limit((string) $item['description'], 200, ''),
                'receiptLinePrice' => $item['unit_price_minor'] / 100, 'receiptLineQuantity' => (float) $item['quantity'], 'receiptLineTotal' => $item['total_minor'] / 100,
                'taxCode' => null, 'taxPercent' => $tax['percent'], 'taxID' => $tax['id'],
            ];

            if ($perLine) {
                $key = (string) $tax['id'];
                $taxes[$key] ??= ['taxPercent' => $tax['percent'], 'taxID' => $tax['id'], 'taxAmount' => 0, 'salesAmountWithTax' => 0];
                $taxes[$key]['taxAmount'] += (int) ($item['tax_minor'] ?? 0);
                $taxes[$key]['salesAmountWithTax'] += (int) ($item['net_minor'] ?? $item['total_minor']) + (int) ($item['tax_minor'] ?? 0);
            }
        }

        if ($single !== null) {
            $taxes = [['taxPercent' => $single['percent'], 'taxID' => $single['id'], 'taxAmount' => $document->tax_minor, 'salesAmountWithTax' => $document->total_minor]];
        }

        return [$currency, $inclusive, $lines, array_values($taxes)];
    }

    /**
     * The original fiscal invoice turned into credit-note lines and taxes: same currency, lines and taxes, negative.
     *
     * @return array{0: string, 1: bool, 2: list<array<string, mixed>>, 3: list<array{taxPercent: float|null, taxID: int, taxAmount: int, salesAmountWithTax: int}>}
     */
    private function reversed(ZimraReceipt $original): array
    {
        $p = (array) $original->payload;
        $cents = fn (mixed $v): int => (int) round(((float) $v) * 100);
        $lines = array_map(fn (array $l): array => ['receiptLinePrice' => -abs((float) $l['receiptLinePrice']), 'receiptLineTotal' => -abs((float) $l['receiptLineTotal'])] + $l, (array) $p['receiptLines']);
        $taxes = array_map(fn (array $t): array => ['taxPercent' => $t['taxPercent'], 'taxID' => (int) $t['taxID'], 'taxAmount' => -abs($cents($t['taxAmount'])), 'salesAmountWithTax' => -abs($cents($t['salesAmountWithTax']))], (array) ($p['receiptTaxes'] ?? []));

        return [(string) ($p['receiptCurrency'] ?? $original->currency), (bool) ($p['receiptLinesTaxInclusive'] ?? false), $lines, $taxes];
    }

    /** ZIMRA receipts only in a currency the device may use; never send a wrong currency. */
    private function assertCurrencyAllowed(ZimraDevice $d, string $currency): void
    {
        $allowed = array_map('strtoupper', (array) ($d->config['currencies'] ?? config('zimra.currencies', ['USD', 'ZWG'])));

        if (! in_array($currency, $allowed, true)) {
            throw new BusinessRuleException('zimra_currency', "ZIMRA does not accept {$currency} receipts from this device (it takes ".implode(', ', $allowed).'). Make the invoice in one of those currencies.');
        }
    }

    /**
     * The device's ZIMRA tax for a rate and type: the tax code's own ZIMRA tax id when set, otherwise exempt (no
     * percent), zero-rated (0 %) or the tax with the same percentage. Tax ids always come from the device's table.
     *
     * @return array{id: int, percent: float|null}
     */
    private function taxFor(ZimraDevice $d, int $bps, ?string $kind, ?int $zimraId): array
    {
        $rate = $bps / 100;
        $taxes = collect((array) ($d->config['taxes'] ?? []))->filter(fn (array $t): bool => empty($t['valid_till']) || Carbon::parse($t['valid_till'])->isFuture());
        $match = match (true) {
            $zimraId !== null => $taxes->first(fn (array $t): bool => (int) $t['id'] === $zimraId),
            $kind === 'exempt' => $taxes->first(fn (array $t): bool => $t['percent'] === null),
            $rate > 0 => $taxes->first(fn (array $t): bool => $t['percent'] !== null && abs((float) $t['percent'] - $rate) < 0.001),
            default => $taxes->first(fn (array $t): bool => $t['percent'] !== null && (float) $t['percent'] === 0.0) ?? $taxes->first(fn (array $t): bool => $t['percent'] === null),
        };

        if ($match === null) {
            throw new BusinessRuleException('zimra_tax', match (true) {
                $zimraId !== null => "This device has no ZIMRA tax with id {$zimraId}. Sync the device, or fix the tax code in Business Settings > Tax.",
                $kind === 'exempt' => 'ZIMRA has no exempt tax for this device. Sync the device and try again.',
                $rate > 0 => "ZIMRA has no {$rate}% tax rate for this device. Use one of its rates, or sync the device.",
                default => 'ZIMRA has no zero-rated or exempt tax for this device. Sync the device and try again.',
            });
        }

        return ['id' => (int) $match['id'], 'percent' => $match['percent'] === null ? null : (float) $match['percent']];
    }

    /**
     * @param  array<string, array<string, mixed>>  $counters
     * @param  array{id: int, percent: float|null}|null  $tax
     */
    private function count(array &$counters, string $type, string $currency, ?array $tax, int $minor, ?string $money = null): void
    {
        $key = implode('|', [$type, $currency, $tax['id'] ?? '', $money ?? '']);
        $counters[$key] ??= ['type' => $type, 'currency' => $currency, 'taxPercent' => $tax['percent'] ?? null, 'taxID' => $tax['id'] ?? null, 'moneyType' => $money, 'valueMinor' => 0];
        $counters[$key]['valueMinor'] += $minor;
    }

    private function resetDay(ZimraDevice $d): void
    {
        $d->forceFill(['receipt_counter' => 0, 'last_hash' => null, 'day_counters' => [], 'fiscal_day_opened_at' => null, 'fiscal_day_date' => null]);
    }

    private function requireRegistered(ZimraDevice $d): void
    {
        $d->isRegistered() || throw new BusinessRuleException('zimra_unregistered', 'Register the device with ZIMRA first.');
    }

    private function client(ZimraDevice $device): FdmsClient
    {
        return new FdmsClient($device);
    }

    /**
     * One fiscal operation at a time per device, on a freshly read row.
     *
     * @template T
     *
     * @param  callable(ZimraDevice): T  $work
     * @return T
     */
    private function locked(ZimraDevice $device, callable $work): mixed
    {
        return DB::transaction(function () use ($device, $work) {
            $fresh = ZimraDevice::query()->withoutGlobalScopes()->whereKey($device->id)->lockForUpdate()->firstOrFail();

            return $work($fresh);
        });
    }

    private function remember(Business $business, Throwable $e): void
    {
        Log::warning('ZIMRA: '.$e->getMessage(), ['business' => $business->id]);
        ZimraDevice::query()->forBusiness($business)->update(['last_error' => substr($e->getMessage(), 0, 500)]);
    }
}
