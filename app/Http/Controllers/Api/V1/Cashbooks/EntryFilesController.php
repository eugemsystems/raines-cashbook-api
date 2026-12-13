<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Business;
use App\Models\Entry;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\EntryFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Anyone who can see the book can open an entry's files; changing them needs the right to change the entry. */
class EntryFilesController extends CashbookController
{
    public function __construct(private readonly EntryFileService $files, private readonly BusinessAccess $access) {}

    public function index(Request $request, Business $business, string $book, string $entry): JsonResponse
    {
        return response()->json(['data' => $this->files->present($this->entry($request, $business, $book, $entry))]);
    }

    public function store(Request $request, Business $business, string $book, string $entry): JsonResponse
    {
        $row = $this->entry($request, $business, $book, $entry, change: true);
        $types = implode(',', (array) config('entry_files.extensions'));
        $max = (int) config('entry_files.max_per_entry');
        $kb = (int) config('entry_files.max_file_kb');

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.$max],
            'files.*' => ['file', 'max:'.$kb, 'extensions:'.$types, 'mimes:'.$types],
        ], [
            'files.max' => "Attach at most {$max} files.",
            'files.*.max' => 'Each file may be up to '.intdiv($kb, 1024).' MB.',
            'files.*.extensions' => 'Attach images or PDF files only.',
            'files.*.mimes' => 'Attach images or PDF files only.',
            'files.*.uploaded' => 'A file did not upload. It may be too large.',
        ]);

        $this->files->add($business, $request->user(), $row, array_values((array) $request->file('files')));

        return response()->json(['data' => $this->files->present($row)], 201);
    }

    public function show(Request $request, Business $business, string $book, string $entry, string $file): StreamedResponse
    {
        return $this->files->download($this->entry($request, $business, $book, $entry), $file);
    }

    public function destroy(Request $request, Business $business, string $book, string $entry, string $file): Response
    {
        $this->files->remove($this->entry($request, $business, $book, $entry, change: true), $file);

        return response()->noContent();
    }

    private function entry(Request $request, Business $business, string $book, string $ulid, bool $change = false): Entry
    {
        $model = $this->book($request, $business, $book);
        $entry = Entry::query()->forBusiness($business)->where('book_id', $model->id)->where('ulid', $ulid)->firstOrFail();

        if ($change) {
            abort_unless($this->access->canModifyEntry($request->user(), $business, $entry, 'update'), 403, 'You cannot change this entry.');
        }

        return $entry;
    }
}
