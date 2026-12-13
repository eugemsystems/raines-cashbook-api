<?php

namespace App\Services\Imports;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\ImportBatch;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\LedgerAggregates;
use App\Support\CsvSafe;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Bulk import of entries (into one book) or contacts, in steps: upload -> map columns -> validate -> commit -> (undo).
 *
 * Validation streams the CSV and writes one JSON line per valid row (`.rows.jsonl`) plus an errors CSV. Commit reads
 * those lines in chunks of `reports.import.chunk`, one transaction per chunk, and records how far it got
 * (`committed_through`) so a crashed run resumes instead of starting over. Every entry goes through EntryService, so
 * balances, revisions and audit stay correct, and carries `import_batch_id` so the whole batch can be undone.
 */
class ImportService
{
    public const ENTRY_FIELDS = ['date', 'type', 'amount', 'amount_in', 'amount_out', 'remarks', 'contact', 'category', 'payment_mode'];

    public const CONTACT_FIELDS = ['name', 'phone', 'type'];

    private const GUESS = [
        'date' => ['date', 'entry date', 'transaction date', 'day'],
        'type' => ['type', 'entry type', 'cash in/out', 'direction'],
        'amount' => ['amount', 'value', 'total'],
        'amount_in' => ['cash in', 'in', 'credit', 'income', 'received'],
        'amount_out' => ['cash out', 'out', 'debit', 'expense', 'paid'],
        'remarks' => ['remarks', 'description', 'details', 'note', 'notes', 'narration', 'memo'],
        'contact' => ['contact', 'party', 'customer', 'supplier', 'name'],
        'category' => ['category'],
        'payment_mode' => ['payment mode', 'payment method', 'mode', 'method'],
        'phone' => ['phone', 'mobile', 'phone number', 'cell'],
    ];

    public function __construct(
        private readonly MobileMoneyStatement $statements,
        private readonly ImportFileReader $reader,
        private readonly ImportRowMapper $mapper,
        private readonly EntryService $entries,
        private readonly AuditLogService $audit,
        private readonly LedgerAggregates $aggregates,
    ) {}

    public function upload(Business $business, User $actor, ?Book $book, UploadedFile $file, string $kind, ?string $ip = null, ?string $wallet = null): ImportBatch
    {
        $batch = ImportBatch::create([
            'business_id' => $business->id, 'book_id' => $book?->id, 'created_by' => $actor->id, 'kind' => $kind,
            'status' => 'uploaded', 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'file_path' => '',
        ]);

        $relative = "imports/{$business->id}/{$batch->ulid}.csv";
        Storage::disk('local')->makeDirectory("imports/{$business->id}");

        try {
            $max = (int) config('reports.import.default_max_rows', 100000);

            if ($wallet !== null) {
                // A mobile money statement is tidied into plain entries first, then follows the same steps as any file.
                $statement = $this->statements->convert($this->reader->allRows($file, $max), $business->currency, $wallet);
                $info = $this->reader->store(Storage::disk('local')->path($relative), MobileMoneyStatement::HEADERS, $statement['rows']);
            } else {
                $info = $this->reader->normalise($file, Storage::disk('local')->path($relative), $max);
            }
        } catch (\Throwable $e) {
            $batch->delete();
            Storage::disk('local')->delete($relative);

            throw $e;
        }

        $batch->update(['file_path' => $relative, 'headers' => $info['headers'], 'sample' => $info['sample'], 'total_rows' => $info['total'], 'mapping' => $this->guess($info['headers'], $kind),
            'options' => $wallet === null ? null : ['source' => 'mobile_money', 'notes' => $statement['notes'] ?? []]]);
        $this->audit->record('import.uploaded', $actor, $business, ['batch' => $batch->ulid, 'kind' => $kind, 'rows' => $info['total']], $ip);

        return $batch;
    }

    /**
     * @param  array<string, string|null>  $mapping  field => column heading
     * @param  array<string, mixed>  $options
     */
    public function setMapping(ImportBatch $batch, array $mapping, array $options): ImportBatch
    {
        $this->assertStatus($batch, ['uploaded', 'mapped', 'ready']);
        $fields = $batch->kind === 'contacts' ? self::CONTACT_FIELDS : self::ENTRY_FIELDS;
        $headers = (array) $batch->headers;
        $clean = [];
        $errors = [];

        foreach ($mapping as $field => $header) {
            if (! in_array($field, $fields, true) || $header === null || $header === '') {
                continue;
            }

            if (! in_array($header, $headers, true)) {
                $errors["mapping.{$field}"] = "There is no column called \"{$header}\".";

                continue;
            }

            $clean[$field] = $header;
        }

        if ($batch->kind === 'contacts') {
            isset($clean['name']) || $errors['mapping.name'] = 'Choose the column that holds the contact name.';
        } else {
            isset($clean['date']) || $errors['mapping.date'] = 'Choose the column that holds the date.';

            if (! isset($clean['amount']) && ! isset($clean['amount_in']) && ! isset($clean['amount_out'])) {
                $errors['mapping.amount'] = 'Choose the amount column, or the cash in and cash out columns.';
            }

            if ((isset($clean['amount_in']) || isset($clean['amount_out'])) && isset($clean['amount'])) {
                $errors['mapping.amount'] = 'Use either one amount column or separate cash in / cash out columns, not both.';
            }

            if ($batch->book_id === null) {
                $errors['book_id'] = 'Choose the book to import into.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $batch->update([
            'mapping' => $clean, 'options' => $options + array_intersect_key((array) $batch->options, ['source' => 1, 'notes' => 1]), 'status' => 'mapped', 'created' => null,
            'valid_rows' => 0, 'error_rows' => 0, 'duplicate_rows' => 0, 'errors_path' => null, 'error' => null,
        ]);

        return $batch;
    }

    /** Checks every row against the mapping; writes the valid ones to the staging file and the bad ones to the errors CSV. */
    public function validate(ImportBatch $batch): ImportBatch
    {
        $this->assertStatus($batch, ['mapped', 'ready']);
        $business = Business::query()->findOrFail($batch->business_id);
        $disk = Storage::disk('local');
        $options = (array) $batch->options;
        $cols = $this->columns($batch);

        $batch->update(['status' => 'validating']);

        $rowsPath = $this->path($batch, 'rows.jsonl');
        $errorsRelative = "imports/{$business->id}/{$batch->ulid}.errors.csv";
        $in = fopen($disk->path($batch->file_path), 'rb');
        $rows = fopen($rowsPath, 'wb');
        $errs = fopen($disk->path($errorsRelative), 'wb');

        if ($in === false || $rows === false || $errs === false) {
            throw new BusinessRuleException('import_unreadable', 'The import file could not be opened.');
        }

        fputcsv($errs, ['Row', 'Problem'], ',', '"', '\\');
        fgetcsv($in, 0, ',', '"', '\\'); // header

        $isEntries = $batch->kind === 'entries';
        $refs = $isEntries ? $this->references($business) : null;
        $existing = $isEntries ? [] : $this->existingContactNames($business);
        $missing = ['contacts' => [], 'categories' => [], 'payment_modes' => []];
        $problems = []; // the first rows with problems, shown on screen
        $kinds = [];    // each kind of problem (quoted values left out) => [rows, first example]
        $candidates = [];
        $valid = 0;
        $invalid = 0;
        $line = 1;
        $minDate = null;
        $maxDate = null;

        while (($row = fgetcsv($in, 0, ',', '"', '\\')) !== false) {
            $line++;
            $result = $isEntries ? $this->mapper->entry($row, $cols, $options) : $this->mapper->contact($row, $cols);
            $errors = $result['errors'];
            $data = $result['data'];

            if ($isEntries && $errors === []) {
                $errors = $this->checkReferences($data, $refs ?? [], (bool) ($options['create_missing'] ?? false), $missing);
            }

            if ($errors !== []) {
                $invalid++;
                $text = implode(' ', $errors);
                fputcsv($errs, [$line, $text], ',', '"', '\\');
                count($problems) < 10 && $problems[] = ['row' => $line, 'problem' => $text];

                foreach ($errors as $error) {
                    $kind = (string) preg_replace('/"[^"]*"/', '""', $error);
                    $kinds[$kind] = [($kinds[$kind][0] ?? 0) + 1, $kinds[$kind][1] ?? ['row' => $line, 'problem' => $error]];
                }

                continue;
            }

            if ($isEntries) {
                $minDate = $minDate === null || $data['date'] < $minDate ? $data['date'] : $minDate;
                $maxDate = $maxDate === null || $data['date'] > $maxDate ? $data['date'] : $maxDate;
                $candidates[$valid] = $this->key($data);
            } else {
                $data['dup'] = isset($existing[mb_strtolower($data['name'])]);
                $existing[mb_strtolower($data['name'])] = true; // a repeat inside the file is a duplicate too
            }

            $data['row'] = $line;
            fwrite($rows, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            $valid++;
        }

        fclose($in);
        fclose($rows);
        fclose($errs);

        $duplicates = 0;

        if ($isEntries && $valid > 0) {
            $duplicates = $this->markDuplicates($batch, $business, $rowsPath, $candidates, (string) $minDate, (string) $maxDate);
        } elseif (! $isEntries) {
            $duplicates = $this->countDuplicates($rowsPath);
        }

        uasort($kinds, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $summary = array_map(fn (array $k): array => ['rows' => $k[0], 'row' => $k[1]['row'], 'problem' => $k[1]['problem']], array_values(array_slice($kinds, 0, 5)));

        $batch->update([
            'status' => $valid > 0 ? 'ready' : 'failed',
            'error' => $valid > 0 ? null : $this->whyNothing($invalid, $summary),
            'valid_rows' => $valid, 'error_rows' => $invalid, 'duplicate_rows' => $duplicates, 'errors_path' => $errorsRelative,
            'created' => null, 'committed_through' => 0, 'imported_rows' => 0, 'skipped_rows' => 0,
            'options' => array_diff_key($options, ['problems' => 1, 'problem_kinds' => 1]) + ['will_create' => array_map('array_values', $missing), 'problems' => $problems, 'problem_kinds' => $summary],
        ]);

        return $batch;
    }

    /**
     * Why nothing could be imported, in words: the commonest problem with an example row, and what to change.
     *
     * @param  list<array{rows: int, row: int, problem: string}>  $kinds
     */
    private function whyNothing(int $invalid, array $kinds): string
    {
        if ($invalid === 0 || $kinds === []) {
            return 'The file has no rows to import. The first row must be the column headings, with one entry on each row below it.';
        }

        $top = $kinds[0];
        $text = ($top['rows'] >= $invalid ? ($invalid === 1 ? 'The only row' : "All {$invalid} rows") : "{$top['rows']} of the {$invalid} rows")
            ." have this problem: {$top['problem']} (first on row {$top['row']}).";
        $hint = match (true) {
            str_starts_with($top['problem'], 'Date "') => ' Choose the date format that matches your file in "Match columns" (for example 31/01/2025), or pick the right date column.',
            str_starts_with($top['problem'], 'Date is missing') => ' Check that the Date field is matched to the column that holds the dates.',
            str_contains($top['problem'], 'mount') => ' Check that the Amount field (or the Cash in / Cash out fields) is matched to the right column, and that amounts are numbers such as 150 or 1,250.50.',
            str_starts_with($top['problem'], 'Type "') => ' Use words such as "in", "out", "cash in", "cash out", "credit" or "debit", or choose what to do when there is no type.',
            str_starts_with($top['problem'], 'Phone') => ' Write phone numbers with the country code, for example +263771234567.',
            default => '',
        };

        return 'No rows could be imported. '.$text.$hint.' Fix the file and upload it again. The rows with problems are listed below and in the download.';
    }

    /** Imports the validated rows. Safe to call again after a crash: it carries on from `committed_through`. */
    public function commit(ImportBatch $batch, User $actor, ?string $ip = null): ImportBatch
    {
        $this->assertStatus($batch, ['ready', 'importing']);
        $business = Business::query()->findOrFail($batch->business_id);
        $options = (array) $batch->options;

        if ($batch->status === 'ready') {
            $batch->update(['status' => 'importing', 'committed_through' => 0, 'imported_rows' => 0, 'skipped_rows' => 0]);
        }

        $book = $batch->kind === 'entries' ? Book::query()->forBusiness($business)->findOrFail($batch->book_id) : null;

        if ($batch->created === null) {
            $batch->update(['created' => $this->createMissing($batch, $business, (array) ($options['will_create'] ?? []))]);
        }

        $maps = $batch->kind === 'entries' ? $this->idMaps($business) : [];
        $rows = fopen($this->path($batch, 'rows.jsonl'), 'rb') ?: throw new BusinessRuleException('import_unreadable', 'The staged rows are missing. Validate the import again.');
        $errs = fopen(Storage::disk('local')->path((string) $batch->errors_path), 'ab');
        $skipDuplicates = (bool) ($options['skip_duplicates'] ?? true);

        for ($i = 0; $i < $batch->committed_through; $i++) {
            fgets($rows);
        }

        $chunk = max(1, (int) config('reports.import.chunk', 500));

        while (! feof($rows)) {
            $lines = [];

            while (count($lines) < $chunk && ($l = fgets($rows)) !== false) {
                $lines[] = $l;
            }

            if ($lines === []) {
                break;
            }

            DB::transaction(function () use ($lines, $batch, $business, $actor, $book, $maps, $skipDuplicates, $errs, $ip): void {
                $imported = 0;
                $skipped = 0;

                $this->aggregates->buffered(function () use ($lines, $business, $batch, $actor, $book, $maps, $skipDuplicates, $errs, $ip, &$imported, &$skipped): void {

                    foreach ($lines as $json) {
                        $data = (array) json_decode($json, true);

                        if ($skipDuplicates && ($data['dup'] ?? false)) {
                            $skipped++;

                            continue;
                        }

                        try {
                            DB::transaction(fn () => $book === null
                                ? $this->storeContact($business, $batch, $data)
                                : $this->entries->create($business, $actor, $book, $this->entryData($data, $maps, $batch), $ip, 'import'));
                            $imported++;
                        } catch (ValidationException|BusinessRuleException $e) {
                            $skipped++;
                            $message = $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage();
                            $errs !== false && fputcsv($errs, [$data['row'] ?? '', $message], ',', '"', '\\');
                        }
                    }

                });

                $batch->update([
                    'committed_through' => $batch->committed_through + count($lines),
                    'imported_rows' => $batch->imported_rows + $imported,
                    'skipped_rows' => $batch->skipped_rows + $skipped,
                ]);
            });
        }

        fclose($rows);
        $errs !== false && fclose($errs);

        $batch->update(['status' => 'done', 'committed_at' => now()]);
        $this->audit->record('import.committed', $actor, $business, ['batch' => $batch->ulid, 'kind' => $batch->kind, 'imported' => $batch->imported_rows, 'skipped' => $batch->skipped_rows], $ip);

        return $batch;
    }

    /** Before commit: forget the upload. After commit: remove everything the import added. */
    public function undo(ImportBatch $batch, User $actor, ?string $ip = null): ImportBatch
    {
        // The commit job holds this lock while it runs: undoing underneath it would leave half an import behind.
        $lock = Cache::lock("import:{$batch->id}", 3600);

        if (! $lock->get()) {
            throw new BusinessRuleException('import_running', 'This import is still running. Wait for it to finish, then undo it.');
        }

        try {
            return $this->doUndo($batch, $actor, $ip);
        } finally {
            $lock->release();
        }
    }

    private function doUndo(ImportBatch $batch, User $actor, ?string $ip): ImportBatch
    {
        $batch->refresh();
        $business = Business::query()->findOrFail($batch->business_id);

        if (in_array($batch->status, ['done', 'importing', 'failed'], true) && $batch->committed_through > 0) {
            Entry::query()->forBusiness($business)->where('import_batch_id', $batch->id)->orderBy('id')->chunkById(200, function ($entries) use ($business, $actor, $ip): void {
                foreach ($entries as $entry) {
                    $this->entries->delete($business, $actor, $entry, $ip, false);
                }
            });

            foreach (Entry::withTrashed()->forBusiness($business)->where('import_batch_id', $batch->id)->distinct()->pluck('book_id') as $bookId) {
                $this->aggregates->refreshLastEntry((int) $bookId);
            }

            Contact::query()->forBusiness($business)->where('import_batch_id', $batch->id)->delete();
            $this->removeCreatedReferences($business, (array) $batch->created);
            $batch->update(['status' => 'undone', 'undone_at' => now()]);
            $this->audit->record('import.undone', $actor, $business, ['batch' => $batch->ulid], $ip);
        } else {
            $this->assertStatus($batch, ['uploaded', 'mapped', 'ready', 'failed', 'validating']);
            $batch->update(['status' => 'cancelled']);
        }

        foreach ([$batch->file_path, $this->relative($batch, 'rows.jsonl')] as $file) {
            Storage::disk('local')->delete($file);
        }

        return $batch;
    }

    /** @return array{headers: list<string>, rows: list<list<string>>} */
    public function template(string $kind): array
    {
        return $kind === 'contacts'
            ? ['headers' => ['Name', 'Phone', 'Type'], 'rows' => [['Moyo Traders', '+263771234567', 'supplier'], ['Chipo Ncube', '', 'customer']]]
            : ['headers' => ['Date', 'Type', 'Amount', 'Remarks', 'Contact', 'Category', 'Payment mode'], 'rows' => [
                ['2025-01-15', 'in', '250.00', 'Sale of goods', 'Chipo Ncube', 'Sales', 'Cash'],
                ['2025-01-16', 'out', '80.50', 'Fuel', '', 'Transport', 'EcoCash'],
            ]];
    }

    /** @return list<string> the first rows of the errors file, for the review screen */
    public function errorPreview(ImportBatch $batch, int $limit = 50): array
    {
        if ($batch->errors_path === null || ! Storage::disk('local')->exists($batch->errors_path)) {
            return [];
        }

        $out = [];
        $h = fopen(Storage::disk('local')->path($batch->errors_path), 'rb');

        if ($h === false) {
            return [];
        }

        fgetcsv($h, 0, ',', '"', '\\');

        while (count($out) < $limit && ($r = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
            $out[] = 'Row '.($r[0] ?? '?').': '.($r[1] ?? '');
        }

        fclose($h);

        return $out;
    }

    /** The errors file with spreadsheet-formula protection, as it is handed to the user. */
    public function safeErrorsCsv(ImportBatch $batch): string
    {
        $h = fopen('php://temp', 'w+b');

        if ($h === false || $batch->errors_path === null) {
            return '';
        }

        $src = fopen(Storage::disk('local')->path($batch->errors_path), 'rb');

        while ($src !== false && ($r = fgetcsv($src, 0, ',', '"', '\\')) !== false) {
            fputcsv($h, array_map(fn ($v): string => CsvSafe::cell((string) $v), $r), ',', '"', '\\');
        }

        $src !== false && fclose($src);
        rewind($h);

        return "\xEF\xBB\xBF".stream_get_contents($h);
    }

    // ---------------------------------------------------------------------------------------------------------------

    /** @param list<string> $allowed */
    private function assertStatus(ImportBatch $batch, array $allowed): void
    {
        if (! in_array($batch->status, $allowed, true)) {
            throw new BusinessRuleException('import_wrong_state', "This import is {$batch->status}; that step is not available.");
        }
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function guess(array $headers, string $kind): array
    {
        $fields = $kind === 'contacts' ? ['name' => ['name', 'contact', 'full name'], 'phone' => self::GUESS['phone'], 'type' => ['type']] : array_diff_key(self::GUESS, ['phone' => 1]);
        $lower = array_map('mb_strtolower', $headers);
        $out = [];

        foreach ($fields as $field => $names) {
            foreach ($names as $name) {
                $i = array_search($name, $lower, true);

                if ($i !== false && ! in_array($headers[$i], $out, true)) {
                    $out[$field] = $headers[$i];

                    break;
                }
            }
        }

        if ($kind === 'entries' && isset($out['amount']) && (isset($out['amount_in']) || isset($out['amount_out']))) {
            unset($out['amount']);
        }

        return $out;
    }

    /** @return array<string, int|null> */
    private function columns(ImportBatch $batch): array
    {
        $headers = (array) $batch->headers;
        $cols = [];

        foreach ((array) $batch->mapping as $field => $header) {
            $i = array_search($header, $headers, true);
            $cols[(string) $field] = $i === false ? null : (int) $i;
        }

        return $cols;
    }

    /** @return array{contacts: array<string, bool>, categories: array<string, string>, modes: array<string, bool>} */
    private function references(Business $business): array
    {
        return [
            'contacts' => Contact::query()->forBusiness($business)->pluck('name')->mapWithKeys(fn ($n): array => [mb_strtolower((string) $n) => true])->all(),
            'categories' => Category::query()->forBusiness($business)->whereNull('archived_at')->get(['name', 'kind'])->mapWithKeys(fn ($c): array => [mb_strtolower($c->name) => $c->kind])->all(),
            'modes' => PaymentMode::query()->forBusiness($business)->whereNull('archived_at')->pluck('name')->mapWithKeys(fn ($n): array => [mb_strtolower((string) $n) => true])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $refs
     * @param  array<string, array<string, string>>  $missing  collects the names that will be created
     * @return list<string>
     */
    private function checkReferences(array $data, array $refs, bool $create, array &$missing): array
    {
        $errors = [];

        foreach (['contact' => ['contacts', 'contacts'], 'payment_mode' => ['modes', 'payment_modes']] as $field => [$set, $bucket]) {
            $name = $data[$field];

            if ($name === null || isset($refs[$set][mb_strtolower((string) $name)])) {
                continue;
            }

            $create ? $missing[$bucket][mb_strtolower((string) $name)] = (string) $name : $errors[] = ucfirst(str_replace('_', ' ', $field))." \"{$name}\" does not exist.";
        }

        $category = $data['category'];

        if ($category !== null) {
            $kind = $refs['categories'][mb_strtolower((string) $category)] ?? null;

            if ($kind === null) {
                $create ? $missing['categories'][mb_strtolower((string) $category)] = (string) $category : $errors[] = "Category \"{$category}\" does not exist.";
            } elseif ($kind !== 'both' && $kind !== $data['type']) {
                $errors[] = "Category \"{$category}\" is not for cash ".($data['type'] === 'in' ? 'in' : 'out').' entries.';
            }
        }

        return $errors;
    }

    /** @param array<string, mixed> $d */
    private function key(array $d): string
    {
        return $d['date'].'|'.EntryType::fromKey((string) $d['type'])->value.'|'.$d['amount_minor'].'|'.mb_strtolower((string) ($d['remarks'] ?? ''));
    }

    /**
     * Flags rows that match an entry already in the book (same day, type, amount and remarks).
     *
     * @param  array<int, string>  $candidates  staged row index => key
     */
    private function markDuplicates(ImportBatch $batch, Business $business, string $rowsPath, array $candidates, string $min, string $max): int
    {
        $tz = $business->timezone ?: 'UTC';
        $from = CarbonImmutable::parse($min, $tz)->startOfDay()->utc();
        $to = CarbonImmutable::parse($max, $tz)->endOfDay()->utc();
        $existing = [];

        foreach (DB::table('entries')->where('book_id', $batch->book_id)->whereNull('deleted_at')->whereBetween('entry_at', [$from, $to])->select(['entry_at', 'type', 'amount_minor', 'remarks'])->cursor() as $e) {
            $day = CarbonImmutable::parse((string) $e->entry_at, 'UTC')->setTimezone($tz)->toDateString();
            $existing[$day.'|'.$e->type.'|'.$e->amount_minor.'|'.mb_strtolower((string) ($e->remarks ?? ''))] = true;
        }

        if ($existing === []) {
            return 0;
        }

        $tmp = $rowsPath.'.tmp';
        $in = fopen($rowsPath, 'rb');
        $out = fopen($tmp, 'wb');
        $i = 0;
        $count = 0;

        while ($in !== false && $out !== false && ($line = fgets($in)) !== false) {
            if (isset($existing[$candidates[$i]])) {
                $d = (array) json_decode($line, true);
                $d['dup'] = true;
                $line = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
                $count++;
            }

            fwrite($out, $line);
            $i++;
        }

        $in !== false && fclose($in);
        $out !== false && fclose($out);
        rename($tmp, $rowsPath);

        return $count;
    }

    private function countDuplicates(string $rowsPath): int
    {
        $n = 0;
        $h = fopen($rowsPath, 'rb');

        while ($h !== false && ($l = fgets($h)) !== false) {
            $n += str_contains($l, '"dup":true') ? 1 : 0;
        }

        $h !== false && fclose($h);

        return $n;
    }

    /** @return array<string, bool> */
    private function existingContactNames(Business $business): array
    {
        return Contact::query()->forBusiness($business)->pluck('name')->mapWithKeys(fn ($n): array => [mb_strtolower((string) $n) => true])->all();
    }

    /**
     * @param  array<string, mixed>  $names
     * @return array<string, list<int>>
     */
    private function createMissing(ImportBatch $batch, Business $business, array $names): array
    {
        $created = ['contacts' => [], 'categories' => [], 'payment_modes' => []];

        if ($batch->kind !== 'entries') {
            return $created;
        }

        DB::transaction(function () use ($business, $names, &$created): void {
            foreach ((array) ($names['contacts'] ?? []) as $name) {
                $created['contacts'][] = Contact::create(['business_id' => $business->id, 'name' => $name, 'type' => 'customer'])->id;
            }

            foreach ((array) ($names['categories'] ?? []) as $name) {
                $created['categories'][] = Category::create(['business_id' => $business->id, 'name' => $name, 'kind' => 'both'])->id;
            }

            foreach ((array) ($names['payment_modes'] ?? []) as $name) {
                $created['payment_modes'][] = PaymentMode::create(['business_id' => $business->id, 'name' => $name])->id;
            }
        });

        return $created;
    }

    /** @return array{contacts: array<string, string>, categories: array<string, string>, modes: array<string, string>} lower-cased name => ulid */
    private function idMaps(Business $business): array
    {
        $map = fn ($q) => $q->get(['name', 'ulid'])->mapWithKeys(fn ($m): array => [mb_strtolower((string) $m->name) => (string) $m->ulid])->all();

        return [
            'contacts' => $map(Contact::query()->forBusiness($business)),
            'categories' => $map(Category::query()->forBusiness($business)->whereNull('archived_at')),
            'modes' => $map(PaymentMode::query()->forBusiness($business)->whereNull('archived_at')),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, array<string, string>>  $maps
     * @return array<string, mixed>
     */
    private function entryData(array $d, array $maps, ImportBatch $batch): array
    {
        return [
            'type' => $d['type'], 'amount' => $d['amount'], 'entry_at' => $d['date'], 'remarks' => $d['remarks'],
            'contact_id' => $d['contact'] === null ? null : ($maps['contacts'][mb_strtolower((string) $d['contact'])] ?? null),
            'category_id' => $d['category'] === null ? null : ($maps['categories'][mb_strtolower((string) $d['category'])] ?? null),
            'payment_mode_id' => $d['payment_mode'] === null ? null : ($maps['modes'][mb_strtolower((string) $d['payment_mode'])] ?? null),
            'import_batch_id' => $batch->id,
        ];
    }

    /** @param array<string, mixed> $d */
    private function storeContact(Business $business, ImportBatch $batch, array $d): void
    {
        $contact = new Contact(['name' => $d['name'], 'phone_e164' => $d['phone'], 'type' => $d['type']]);
        $contact->business_id = $business->id;
        $contact->import_batch_id = $batch->id;
        $contact->save();
    }

    /** @param array<string, mixed> $created */
    private function removeCreatedReferences(Business $business, array $created): void
    {
        $contacts = array_map('intval', (array) ($created['contacts'] ?? []));
        $categories = array_map('intval', (array) ($created['categories'] ?? []));
        $modes = array_map('intval', (array) ($created['payment_modes'] ?? []));

        // Only those no remaining entry uses (undoing never touches data a user has added since).
        $unused = fn (string $column, array $ids): array => array_values(array_diff($ids, DB::table('entries')->where('business_id', $business->id)->whereNull('deleted_at')->whereIn($column, $ids)->pluck($column)->map(fn ($v): int => (int) $v)->all()));

        Contact::query()->forBusiness($business)->whereIn('id', $unused('contact_id', $contacts))->delete();
        Category::query()->forBusiness($business)->whereIn('id', $unused('category_id', $categories))->delete();
        PaymentMode::query()->forBusiness($business)->whereIn('id', $unused('payment_mode_id', $modes))->delete();
    }

    private function relative(ImportBatch $batch, string $suffix): string
    {
        return "imports/{$batch->business_id}/{$batch->ulid}.{$suffix}";
    }

    private function path(ImportBatch $batch, string $suffix): string
    {
        return Storage::disk('local')->path($this->relative($batch, $suffix));
    }
}
