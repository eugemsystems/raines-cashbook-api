<?php

namespace App\Services\Imports;

use App\Exceptions\BusinessRuleException;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Turns an uploaded CSV or XLSX into a clean UTF-8 CSV on disk (header row first, blank rows dropped) so every later
 * step reads one format. Reads row by row: a 100 000-row file never sits in memory.
 */
class ImportFileReader
{
    /**
     * @return array{headers: list<string>, sample: list<list<string>>, total: int}
     *
     * @throws BusinessRuleException
     */
    public function normalise(UploadedFile $file, string $target, int $maxRows): array
    {
        $out = fopen($target, 'wb') ?: throw new BusinessRuleException('import_unreadable', 'The file could not be stored.');
        $headers = [];
        $sample = [];
        $total = 0;

        try {
            foreach ($this->rows($file) as $row) {
                $row = array_values(array_map(fn ($v): string => $this->cell($v), $row));

                if (implode('', $row) === '') {
                    continue;
                }

                if ($headers === []) {
                    $this->assertHeadings($row);
                    $headers = $this->headers($row);
                    fputcsv($out, $headers, ',', '"', '\\');

                    continue;
                }

                if (++$total > $maxRows) {
                    throw new BusinessRuleException('import_too_large', 'This file has more than '.number_format($maxRows).' rows. Split it and import the parts.');
                }

                $row = array_slice(array_pad($row, count($headers), ''), 0, count($headers));
                fputcsv($out, $row, ',', '"', '\\');

                if (count($sample) < 5) {
                    $sample[] = $row;
                }
            }
        } finally {
            fclose($out);
        }

        if ($headers === [] || $total === 0) {
            throw new BusinessRuleException('import_empty', 'The file has no data rows. The first row must be the column headings.');
        }

        return ['headers' => $headers, 'sample' => $sample, 'total' => $total];
    }

    /**
     * Every row of the file as text, for a statement whose headings are not on the first line.
     *
     * @return list<list<string>>
     *
     * @throws BusinessRuleException
     */
    public function allRows(UploadedFile $file, int $maxRows): array
    {
        $all = [];

        foreach ($this->rows($file) as $row) {
            $row = array_values(array_map(fn ($v): string => $this->cell($v), $row));

            if (implode('', $row) === '') {
                continue;
            }

            if (count($all) > $maxRows + 60) {
                throw new BusinessRuleException('import_too_large', 'This file has more than '.number_format($maxRows).' rows. Split it and import the parts.');
            }

            $all[] = $row;
        }

        return $all;
    }

    /**
     * Writes already-tidy rows as the stored CSV, the same way an uploaded file is.
     *
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @return array{headers: list<string>, sample: list<list<string>>, total: int}
     */
    public function store(string $target, array $headers, array $rows): array
    {
        $out = fopen($target, 'wb') ?: throw new BusinessRuleException('import_unreadable', 'The file could not be stored.');
        fputcsv($out, $headers, ',', '"', '\\');

        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '\\');
        }

        fclose($out);

        return ['headers' => $headers, 'sample' => array_slice($rows, 0, 5), 'total' => count($rows)];
    }

    /** @return \Generator<int, array<mixed>> */
    private function rows(UploadedFile $file): \Generator
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'xlsx') {
            $reader = new XlsxReader;

            try {
                $reader->open($file->getRealPath());

                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        yield $row->toArray();
                    }

                    break; // first sheet only
                }
            } catch (\Throwable $e) {
                throw new BusinessRuleException('import_unreadable', 'That spreadsheet could not be read. Save it as .xlsx or .csv and try again.');
            } finally {
                $reader->close();
            }

            return;
        }

        if ($ext === 'json') {
            yield from $this->jsonRows($file);

            return;
        }

        $handle = fopen($file->getRealPath(), 'rb') ?: throw new BusinessRuleException('import_unreadable', 'The file could not be read.');
        $first = fgets($handle);
        rewind($handle);
        $delimiter = $this->delimiter((string) $first);

        try {
            $line = 0;

            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                if ($line++ === 0 && isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
                }

                yield array_map(fn ($v): string => $this->utf8((string) $v), $row);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * JSON: an array of objects, or an object holding one (`{"data": [...]}`). The header is the union of the keys.
     *
     * @return \Generator<int, array<mixed>>
     */
    private function jsonRows(UploadedFile $file): \Generator
    {
        $raw = (string) file_get_contents((string) $file->getRealPath());
        $raw = $this->utf8(preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw);
        $json = json_decode($raw, true);

        if (is_array($json) && ! array_is_list($json)) {
            $json = collect($json)->first(fn ($v): bool => is_array($v) && array_is_list($v)) ?? [$json];
        }

        if (! is_array($json) || $json === [] || ! is_array(reset($json))) {
            throw new BusinessRuleException('import_unreadable', 'That JSON file must contain a list of objects, for example [{"date": "2025-01-15", "type": "in", "amount": 250}].');
        }

        $keys = [];

        foreach ($json as $item) {
            foreach (is_array($item) ? array_keys($item) : [] as $k) {
                $keys[(string) $k] = true;
            }
        }

        $keys = array_keys($keys);
        yield $keys;

        foreach ($json as $item) {
            yield array_map(fn (string $k): string => is_array($item) && isset($item[$k]) ? (is_scalar($item[$k]) ? (string) $item[$k] : (string) json_encode($item[$k])) : '', $keys);
        }
    }

    private function delimiter(string $line): string
    {
        $best = ',';
        $max = 0;

        foreach ([',', ';', "\t", '|'] as $candidate) {
            $n = substr_count($line, $candidate);

            if ($n > $max) {
                $max = $n;
                $best = $candidate;
            }
        }

        return $best;
    }

    private function utf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    private function cell(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }

        return trim(is_scalar($value) ? (string) $value : '');
    }

    /**
     * The first row must be column headings. A first row holding a date or several amounts is data, and would be
     * lost as headings, so the file is refused with the reason.
     *
     * @param  list<string>  $row
     *
     * @throws BusinessRuleException
     */
    private function assertHeadings(array $row): void
    {
        $dates = array_filter($row, fn (string $c): bool => (bool) preg_match('#^\d{1,4}[-/.]\d{1,2}[-/.]\d{1,4}#', trim($c)));
        $numbers = array_filter($row, fn (string $c): bool => (bool) preg_match('/^[-+]?[$]?\d[\d,]*(\.\d+)?$/', trim($c)));

        if ($dates !== [] || count($numbers) >= 2) {
            $shown = implode(', ', array_map(fn (string $c): string => '"'.mb_substr($c, 0, 30).'"', array_slice(array_values($dates ?: $numbers), 0, 3)));

            throw new BusinessRuleException('import_no_headings', "The first row of your file holds data ({$shown}), not column headings. "
                .'Add a first row with a name for each column, such as Date, Amount, Remarks, then upload the file again.');
        }
    }

    /**
     * @param  list<string>  $row
     * @return list<string>
     */
    private function headers(array $row): array
    {
        $seen = [];
        $headers = [];

        foreach ($row as $i => $name) {
            $name = $name === '' ? 'Column '.($i + 1) : mb_substr($name, 0, 100);
            $base = $name;

            for ($n = 2; isset($seen[mb_strtolower($name)]); $n++) {
                $name = "{$base} ({$n})";
            }

            $seen[mb_strtolower($name)] = true;
            $headers[] = $name;
        }

        return $headers;
    }
}
