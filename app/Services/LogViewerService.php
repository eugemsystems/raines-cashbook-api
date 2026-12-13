<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Reads and clears the application's own Laravel log files (storage/logs) —
 * used by the Monitoring module's admin page to show the full entry behind
 * one of Pulse's lightweight recent-exception rows, which only stores a
 * class/location/timestamp, never the full message or stack trace.
 */
class LogViewerService
{
    /**
     * A single log line always starts with Laravel's own timestamp header;
     * every following line until the next one (e.g. a stack trace) belongs
     * to the same entry.
     */
    private const ENTRY_HEADER = '/^\[\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/m';

    private readonly string $directory;

    /**
     * The directory to read/clear — injectable so tests can point this at a
     * throwaway directory instead of truncating the app's real logs.
     */
    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? storage_path('logs');
    }

    /**
     * @return list<string>
     */
    public function logFiles(): array
    {
        if (! File::isDirectory($this->directory)) {
            return [];
        }

        return array_values(collect(File::files($this->directory))
            ->filter(fn ($file) => Str::startsWith($file->getFilename(), 'laravel') && $file->getExtension() === 'log')
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => $file->getPathname())
            ->all());
    }

    /**
     * The most recent entries across every log file, newest first.
     *
     * @return list<string>
     */
    public function recent(int $limit = 100): array
    {
        return $this->matching(null, $limit);
    }

    /**
     * Entries whose text contains $term (case-insensitive) — used to show
     * every log line behind a specific recorded exception class.
     *
     * @return list<string>
     */
    public function search(string $term, int $limit = 50): array
    {
        return $this->matching($term, $limit);
    }

    /**
     * @return list<string>
     */
    private function matching(?string $term, int $limit): array
    {
        $entries = [];

        foreach ($this->logFiles() as $path) {
            // Read at most the last 5MB of a file — enough for many
            // thousands of entries without loading a huge log wholesale.
            $size = File::size($path);
            $offset = max(0, $size - 5 * 1024 * 1024);
            $content = file_get_contents($path, offset: $offset) ?: '';

            preg_match_all(self::ENTRY_HEADER, $content, $headerMatches, PREG_OFFSET_CAPTURE);
            $headers = $headerMatches[0];

            if ($headers === []) {
                continue;
            }

            for ($i = count($headers) - 1; $i >= 0; $i--) {
                $start = $headers[$i][1];
                $end = $headers[$i + 1][1] ?? strlen($content);
                $entry = trim(substr($content, $start, $end - $start));

                // A backslash-qualified class name (e.g. from Pulse's
                // recorded exception class) appears in the log doubled —
                // Monolog JSON-encodes the exception context, and JSON
                // escapes every backslash. Collapsing both sides to a
                // single backslash before comparing matches either form.
                if ($term === null || Str::contains(
                    preg_replace('/\\\\+/', '\\', $entry) ?? $entry,
                    preg_replace('/\\\\+/', '\\', $term) ?? $term,
                    ignoreCase: true,
                )) {
                    $entries[] = $entry;
                }

                if (count($entries) >= $limit) {
                    break 2;
                }
            }
        }

        return $entries;
    }

    public function clear(): void
    {
        foreach ($this->logFiles() as $path) {
            file_put_contents($path, '');
        }
    }
}
