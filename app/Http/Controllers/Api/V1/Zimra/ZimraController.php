<?php

namespace App\Http\Controllers\Api\V1\Zimra;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SalesDocument;
use App\Models\ZimraDevice;
use App\Models\ZimraReceipt;
use App\Services\Zimra\ZimraService;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A business's ZIMRA fiscal device: set it up, run its fiscal day, and fiscalise invoices. */
class ZimraController extends Controller
{
    public function __construct(private readonly ZimraService $zimra) {}

    public function show(Business $business): JsonResponse
    {
        return response()->json(['data' => $this->present($business)]);
    }

    public function update(Request $request, Business $business): JsonResponse
    {
        $device = $this->zimra->device($business);
        $data = $request->validate([
            'environment' => ['sometimes', Rule::in(array_keys(array_filter(['test' => true, 'production' => true, 'simulator' => (bool) config('zimra.simulator')])))],
            'device_id' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'serial_no' => ['sometimes', 'string', 'max:20'],
            'activation_key' => ['sometimes', 'nullable', 'string', 'size:8'],
            'model_name' => ['sometimes', 'string', 'max:100'],
            'model_version' => ['sometimes', 'string', 'max:50'],
            'mode' => ['sometimes', Rule::in(['off', 'auto', 'manual'])],
            'default_hs_code' => ['sometimes', 'nullable', 'digits_between:4,8'],
            'auto_close_day' => ['sometimes', 'boolean'],
            'close_time' => ['sometimes', 'date_format:H:i'],
        ]);

        $identity = array_intersect_key($data, array_flip(['environment', 'device_id', 'serial_no', 'activation_key', 'model_name', 'model_version']));

        if ($device->isRegistered() && array_diff_key($identity, ['activation_key' => 1]) !== []) {
            throw new BusinessRuleException('zimra_locked', 'The device is registered, so its details cannot be changed. Remove the device first if it has no receipts yet.');
        }

        if (($data['mode'] ?? 'off') !== 'off' && ! $device->isRegistered()) {
            throw new BusinessRuleException('zimra_unregistered', 'Register the device with ZIMRA before switching fiscalisation on.');
        }

        $device->fill($data)->save();

        return response()->json(['data' => $this->present($business)]);
    }

    public function register(Business $business): JsonResponse
    {
        $device = $this->zimra->device($business);

        $device->isRegistered() && throw new BusinessRuleException('zimra_registered', 'This device is already registered.');
        $this->zimra->register($business, $device);

        return response()->json(['data' => $this->present($business)]);
    }

    public function sync(Business $business): JsonResponse
    {
        $this->zimra->sync($business, $this->registered($business));

        return response()->json(['data' => $this->present($business)]);
    }

    public function openDay(Business $business): JsonResponse
    {
        $this->zimra->openDay($business, $this->registered($business));

        return response()->json(['data' => $this->present($business)]);
    }

    public function closeDay(Business $business): JsonResponse
    {
        $this->zimra->closeDay($business, $this->registered($business));

        return response()->json(['data' => $this->present($business)]);
    }

    /** Sends whatever is waiting for ZIMRA. */
    public function send(Business $business): JsonResponse
    {
        $this->zimra->flush($business, $this->registered($business));

        return response()->json(['data' => $this->present($business)]);
    }

    public function destroy(Business $business): JsonResponse
    {
        $device = $this->zimra->device($business);

        if (ZimraReceipt::query()->where('business_id', $business->id)->exists()) {
            throw new BusinessRuleException('zimra_has_receipts', 'This device has already issued receipts, so it cannot be removed.');
        }

        $device->delete();

        return response()->json(['data' => $this->present($business)]);
    }

    public function fiscalise(Business $business, string $document): JsonResponse
    {
        $doc = SalesDocument::query()->forBusiness($business)->where('ulid', $document)->firstOrFail();

        if ($doc->kind !== 'invoice' || $doc->status !== 'open') {
            throw new BusinessRuleException('zimra_not_invoice', 'Only an open invoice can be sent to ZIMRA.');
        }

        $this->registered($business);
        $this->zimra->fiscalise($business, $doc);

        return response()->json(['data' => $this->present($business)], 201);
    }

    private function registered(Business $business): ZimraDevice
    {
        $device = $this->zimra->device($business);
        $device->isRegistered() || throw new BusinessRuleException('zimra_unregistered', 'Register the device with ZIMRA first.');

        return $device;
    }

    /** @return array<string, mixed> */
    private function present(Business $business): array
    {
        $d = $this->zimra->device($business);
        $config = (array) $d->config;
        $receipts = ZimraReceipt::query()->where('business_id', $business->id)->with('document')->orderByDesc('receipt_global_no')->limit(20)->get();
        $money = fn (int $minor, string $currency): array => Money::of($minor, $currency)->toArray();

        return [
            'feature' => true,
            'environments' => array_values(array_filter(['test', 'production', config('zimra.simulator') ? 'simulator' : null])),
            'device' => [
                'environment' => $d->environment, 'device_id' => $d->device_id, 'serial_no' => $d->serial_no, 'model_name' => $d->model_name, 'model_version' => $d->model_version,
                'has_activation_key' => $d->activation_key !== null, 'registered' => $d->isRegistered(), 'mode' => $d->mode, 'default_hs_code' => $d->default_hs_code,
                'auto_close_day' => $d->auto_close_day, 'close_time' => $d->close_time, 'certificate_valid_till' => $d->certificate_valid_till?->toIso8601String(),
                'taxpayer' => $d->isRegistered() ? ['name' => $config['taxpayer_name'] ?? null, 'tin' => $config['tin'] ?? null, 'vat_number' => $config['vat_number'] ?? null, 'branch' => $config['branch_name'] ?? null] : null,
                'taxes' => $config['taxes'] ?? [],
                'day' => ['status' => $d->fiscal_day_status, 'open' => $d->dayIsOpen(), 'number' => $d->fiscal_day_no, 'opened_at' => $d->fiscal_day_opened_at?->toIso8601String(), 'receipts' => $d->receipt_counter],
                'last_error' => $d->last_error, 'waiting' => $receipts->where('status', 'pending')->count(),
            ],
            'receipts' => $receipts->map(fn (ZimraReceipt $r): array => [
                'id' => $r->ulid, 'type' => $r->type, 'status' => $r->status, 'number' => $r->document?->number(), 'document_id' => $r->document?->ulid, 'receipt_date' => $r->receipt_date,
                'total' => $money($r->total_minor, $r->currency), 'verification_code' => $r->verification_code, 'errors' => $r->validation_errors ?? [], 'last_error' => $r->last_error,
            ])->values()->all(),
        ];
    }
}
