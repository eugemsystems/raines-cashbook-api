<?php

namespace App\Http\Controllers\Api\V1\Imports;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessImport;
use App\Models\Book;
use App\Models\Business;
use App\Models\ImportBatch;
use App\Services\Businesses\BusinessAccess;
use App\Services\Imports\ImportRowMapper;
use App\Services\Imports\ImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Bulk import of entries and contacts: upload, map columns, validate, commit, undo. Needs `data.import`. */
class ImportsController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly ImportService $imports) {}

    public function template(Request $request, Business $business, string $kind): Response
    {
        abort_unless(in_array($kind, ['entries', 'contacts'], true), 404);
        $t = $this->imports->template($kind);
        $csv = "\xEF\xBB\xBF".implode(',', $t['headers'])."\n".implode("\n", array_map(fn (array $r): string => implode(',', array_map(fn (string $c): string => str_contains($c, ',') ? '"'.$c.'"' : $c, $r)), $t['rows']))."\n";

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$kind}-import-template.csv\""]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['entries', 'contacts'])],
            'book_id' => ['required_if:kind,entries', 'nullable', 'string', 'max:40'],
            'source' => ['sometimes', Rule::in(['file', 'mobile_money'])],
            'wallet' => ['sometimes', 'nullable', 'string', 'max:60'],
            'file' => ['required', 'file', 'max:'.(int) (config('reports.import.max_bytes', 10485760) / 1024), 'extensions:csv,txt,xlsx,json'],
        ]);

        $book = null;

        if ($data['kind'] === 'entries') {
            $book = Book::query()->forBusiness($business)->where('ulid', (string) $data['book_id'])->first();
            abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);
        }

        $this->authorize($request, $business, $book);
        $wallet = ($data['source'] ?? 'file') === 'mobile_money' && $data['kind'] === 'entries' ? (string) ($data['wallet'] ?? 'EcoCash') : null;
        $batch = $this->imports->upload($business, $request->user(), $book, $request->file('file'), $data['kind'], $request->ip(), $wallet);

        return response()->json(['data' => $this->present($batch)], 201);
    }

    public function show(Request $request, Business $business, string $import): JsonResponse
    {
        $batch = $this->find($request, $business, $import);

        return response()->json(['data' => $this->present($batch) + ['errors_preview' => $this->imports->errorPreview($batch)]]);
    }

    public function mapping(Request $request, Business $business, string $import): JsonResponse
    {
        $batch = $this->find($request, $business, $import);
        $data = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:100'],
            'options' => ['sometimes', 'array'],
            'options.date_format' => ['sometimes', Rule::in([...ImportRowMapper::DATE_FORMATS, 'auto'])],
            'options.default_type' => ['sometimes', 'nullable', Rule::in(['in', 'out'])],
            'options.in_values' => ['sometimes', 'array', 'max:30'],
            'options.in_values.*' => ['string', 'max:30'],
            'options.out_values' => ['sometimes', 'array', 'max:30'],
            'options.out_values.*' => ['string', 'max:30'],
            'options.create_missing' => ['sometimes', 'boolean'],
            'options.skip_duplicates' => ['sometimes', 'boolean'],
        ]);

        $options = array_intersect_key((array) ($data['options'] ?? []), array_flip(['date_format', 'default_type', 'in_values', 'out_values', 'create_missing', 'skip_duplicates']));

        return response()->json(['data' => $this->present($this->imports->setMapping($batch, $data['mapping'], $options))]);
    }

    public function validateImport(Request $request, Business $business, string $import): JsonResponse
    {
        $batch = $this->find($request, $business, $import);
        abort_unless(in_array($batch->status, ['mapped', 'ready'], true), 422, 'Map the columns first.');

        ProcessImport::dispatch($batch->id, 'validate');

        return response()->json(['data' => $this->present($batch->refresh())], 202);
    }

    public function commit(Request $request, Business $business, string $import): JsonResponse
    {
        $batch = $this->find($request, $business, $import);
        abort_unless(in_array($batch->status, ['ready', 'importing'], true), 422, 'Check the file before importing it.');

        ProcessImport::dispatch($batch->id, 'commit', $request->user()->id, $request->ip());

        return response()->json(['data' => $this->present($batch->refresh())], 202);
    }

    /** Cancels an import that has not run, or undoes one that has. */
    public function destroy(Request $request, Business $business, string $import): JsonResponse
    {
        $batch = $this->find($request, $business, $import);

        return response()->json(['data' => $this->present($this->imports->undo($batch, $request->user(), $request->ip()))]);
    }

    public function errors(Request $request, Business $business, string $import): Response
    {
        $batch = $this->find($request, $business, $import);
        abort_if($batch->errors_path === null, 404);

        return response($this->imports->safeErrorsCsv($batch), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"import-{$batch->ulid}-errors.csv\""]);
    }

    private function find(Request $request, Business $business, string $ulid): ImportBatch
    {
        $batch = ImportBatch::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
        $book = $batch->book_id === null ? null : Book::query()->forBusiness($business)->find($batch->book_id);

        if ($book !== null) {
            abort_unless($this->access->canAccessBook($request->user(), $business, $book), 404);
        }

        $this->authorize($request, $business, $book);

        return $batch;
    }

    private function authorize(Request $request, Business $business, ?Book $book): void
    {
        abort_unless($this->access->can($request->user(), $business, 'data.import', $book), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function present(ImportBatch $b): array
    {
        return [
            'id' => $b->ulid, 'kind' => $b->kind, 'status' => $b->status, 'file' => $b->original_name,
            'headers' => $b->headers, 'sample' => $b->sample, 'mapping' => $b->mapping,
            'options' => array_diff_key((array) $b->options, ['will_create' => 1, 'notes' => 1, 'problems' => 1, 'problem_kinds' => 1]),
            // The first rows with problems and the commonest kinds, so the screen can say exactly what is wrong.
            'problems' => (array) (($b->options ?? [])['problems'] ?? []),
            'problem_kinds' => (array) (($b->options ?? [])['problem_kinds'] ?? []),
            'notes' => (array) (($b->options ?? [])['notes'] ?? []),
            'will_create' => (array) (($b->options ?? [])['will_create'] ?? []),
            'rows' => ['total' => $b->total_rows, 'valid' => $b->valid_rows, 'errors' => $b->error_rows, 'duplicates' => $b->duplicate_rows, 'imported' => $b->imported_rows, 'skipped' => $b->skipped_rows],
            'error' => $b->error, 'has_errors_file' => $b->errors_path !== null && $b->error_rows + $b->skipped_rows > 0,
            'created_at' => $b->created_at, 'committed_at' => $b->committed_at, 'undone_at' => $b->undone_at,
        ];
    }
}
