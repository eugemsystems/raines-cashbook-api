<?php

namespace App\Services\Ai;

use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\EntrySuggestion;
use App\Models\User;
use App\Support\Money\Currency;
use Illuminate\Http\UploadedFile;

/**
 * Image or PDF of a receipt to structured fields with a vision-capable model. The answer is validated here, stored as a
 * suggestion (a draft for a person to review) and never posted to the ledger.
 */
class ReceiptExtractor
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function __construct(private readonly AiGateway $ai) {}

    /** @return array<string, mixed> */
    public function extract(Business $business, User $user, UploadedFile $file): array
    {
        return $this->extractBytes($business, $user, (string) file_get_contents($file->getRealPath()), (string) $file->getMimeType(), $file->getClientOriginalName());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws BusinessRuleException unsupported file, or the reader is unavailable
     */
    public function extractBytes(Business $business, ?User $user, string $bytes, string $mime, string $name): array
    {
        if (! in_array($mime, self::MIMES, true) || strlen($bytes) > (int) config('ai.max_receipt_bytes', 5 * 1024 * 1024)) {
            throw new BusinessRuleException('unsupported_file', 'Upload a JPG, PNG, WebP or PDF of up to 5 MB.');
        }

        $data = base64_encode($bytes);
        $block = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];

        try {
            $raw = $this->ai->structured(
                $business, $user, 'receipt',
                'You read receipts and invoices. Extract the vendor, date (YYYY-MM-DD), currency (ISO 4217), total including tax, tax amount and line items. Use null for anything you cannot read; never guess.',
                [$block, ['type' => 'text', 'text' => 'Extract the receipt.']],
                ['type' => 'object', 'properties' => [
                    'vendor' => ['type' => ['string', 'null']], 'date' => ['type' => ['string', 'null']], 'currency' => ['type' => ['string', 'null']],
                    'total' => ['type' => ['string', 'null']], 'tax' => ['type' => ['string', 'null']], 'confidence' => ['type' => 'number'],
                    'line_items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['description' => ['type' => 'string'], 'amount' => ['type' => 'string']]]],
                ], 'required' => ['vendor', 'date', 'currency', 'total']],
            );
        } catch (AiUnavailable) {
            throw new BusinessRuleException('ai_unavailable', 'The receipt reader is not available right now. Please enter the entry by hand.');
        }

        $clean = $this->validate($raw, $business);
        $row = EntrySuggestion::create([
            'business_id' => $business->id, 'kind' => 'receipt', 'input_hash' => sha1($bytes), 'input' => mb_substr($name, 0, 200),
            'suggestion' => $clean, 'confidence' => $clean['confidence'], 'source' => 'ai', 'status' => 'pending',
        ]);

        return ['suggestion_id' => $row->ulid, 'status' => 'draft'] + $clean + ['suggested_entry' => [
            'type' => 'out', 'amount' => $clean['total'], 'entry_at' => $clean['date'], 'remarks' => $clean['vendor'], 'currency' => $clean['currency'],
        ]];
    }

    /**
     * Anything the model returned that does not look right becomes null instead of reaching the form.
     *
     * @param  array<string, mixed>  $raw
     * @return array{vendor: string|null, date: string|null, currency: string|null, total: string|null, tax: string|null, confidence: float, line_items: list<array{description: string, amount: string}>}
     */
    public function validate(array $raw, Business $business): array
    {
        $money = fn (mixed $v): ?string => is_string($v) || is_numeric($v) ? (preg_match('/^\d{1,12}(\.\d{1,4})?$/', $s = trim((string) $v)) === 1 && (float) $s > 0 ? $s : null) : null;
        $date = isset($raw['date']) && is_string($raw['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw['date']) === 1 && checkdate((int) substr($raw['date'], 5, 2), (int) substr($raw['date'], 8, 2), (int) substr($raw['date'], 0, 4)) ? $raw['date'] : null;
        $currency = null;

        if (isset($raw['currency']) && is_string($raw['currency'])) {
            try {
                $currency = Currency::of(strtoupper(trim($raw['currency'])))->code;
            } catch (\Throwable) {
                $currency = null;
            }
        }

        $items = [];

        foreach (array_slice((array) ($raw['line_items'] ?? []), 0, 50) as $l) {
            if (is_array($l) && ($amount = $money($l['amount'] ?? null)) !== null) {
                $items[] = ['description' => mb_substr((string) ($l['description'] ?? ''), 0, 200), 'amount' => $amount];
            }
        }

        return [
            'vendor' => isset($raw['vendor']) && is_string($raw['vendor']) && trim($raw['vendor']) !== '' ? mb_substr(trim($raw['vendor']), 0, 120) : null,
            'date' => $date, 'currency' => $currency ?? $business->currency, 'total' => $money($raw['total'] ?? null), 'tax' => $money($raw['tax'] ?? null),
            'confidence' => round(max(0.0, min(1.0, (float) ($raw['confidence'] ?? 0.5))), 3), 'line_items' => $items,
        ];
    }
}
