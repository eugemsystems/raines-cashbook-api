<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Business;
use App\Services\Businesses\BusinessAccess;
use App\Services\Paste\FreeAiReader;
use App\Services\Paste\PastedRecordsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Paste a day sheet as text, review the rows, save them. */
class PastedRecordsController extends CashbookController
{
    public function __construct(private readonly PastedRecordsService $records, private readonly BusinessAccess $access, private readonly FreeAiReader $ai) {}

    public function options(Request $request, Business $business, string $book): JsonResponse
    {
        $this->book($request, $business, $book, 'entries.create');

        return response()->json(['data' => ['ai_provider' => $this->ai->provider()]]);
    }

    public function preview(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');
        $data = $request->validate(['text' => ['required', 'string', 'max:20000'], 'date' => ['required', 'date_format:Y-m-d'], 'use_ai' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->records->preview($business, $model, $data['text'], $data['date'], (bool) ($data['use_ai'] ?? false))]);
    }

    public function store(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'rows' => ['required', 'array', 'min:1', 'max:'.PastedRecordsService::MAX_ROWS],
            'rows.*.type' => ['required', Rule::in(['in', 'out'])],
            'rows.*.amount' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'],
            'rows.*.remarks' => ['nullable', 'string', 'max:1000'],
            'rows.*.category' => ['nullable', 'string', 'max:60'],
        ]);

        $created = $this->records->save($business, $request->user(), $model, $data['date'], $data['rows'], $this->access->can($request->user(), $business, 'reference.manage'), $request->ip());

        return response()->json(['data' => ['created' => $created]], 201);
    }
}
