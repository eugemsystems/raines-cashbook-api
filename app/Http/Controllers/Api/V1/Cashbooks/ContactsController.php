<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Api\V1\Cashbooks\ContactResource;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Entry;
use App\Services\Cashbooks\CreditLedger;
use App\Services\Cashbooks\LedgerSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ContactsController extends CashbookController
{
    public function index(Request $request, Business $business): AnonymousResourceCollection
    {
        $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'type' => ['sometimes', Rule::in(['customer', 'supplier'])], 'limit' => ['sometimes', 'integer', 'between:1,100']]);

        $contacts = Contact::query()->forBusiness($business)
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('search'), fn ($q) => $q->whereRaw("lower(name) like ? escape '\\'", ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower((string) $request->string('search'))).'%']))
            ->orderBy('name')->orderBy('id')->cursorPaginate((int) $request->input('limit', 50));

        return ContactResource::collection($contacts);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $contact = Contact::create(['business_id' => $business->id] + $this->validated($request));

        return (new ContactResource($contact->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $contact): ContactResource
    {
        $model = $this->find($business, $contact);
        $model->update($this->validated($request, partial: true));

        return new ContactResource($model);
    }

    public function destroy(Business $business, string $contact, CreditLedger $credit): Response
    {
        $model = $this->find($business, $contact);

        if ($credit->hasBalance($business, $model)) {
            throw new BusinessRuleException('contact_has_balance', "{$model->name} still has a balance under Who owes me. Record the payment, or remove those records, before deleting them.");
        }

        $model->delete(); // entries keep their (nulled-on-hard-delete) link; soft delete hides it

        return response()->noContent();
    }

    public function summary(Business $business, string $contact, LedgerSummaryService $summary): JsonResponse
    {
        $model = $this->find($business, $contact);
        $query = Entry::query()->forBusiness($business)->where('contact_id', $model->id);
        $totals = $summary->totals($query, $business);

        return response()->json(['data' => $totals + [
            'last_entry_at' => Entry::query()->forBusiness($business)->where('contact_id', $model->id)->max('entry_at'),
        ]]);
    }

    private function find(Business $business, string $ulid): Contact
    {
        return Contact::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'type' => ['sometimes', Rule::in(['customer', 'supplier'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ], ['phone.regex' => 'Enter the phone number in international format, e.g. +263771234567.']);

        if (array_key_exists('phone', $data)) {
            $data['phone_e164'] = $data['phone'];
            unset($data['phone']);
        }

        return $data;
    }
}
