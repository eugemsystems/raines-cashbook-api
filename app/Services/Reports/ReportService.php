<?php

namespace App\Services\Reports;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\ReportRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryFilter;
use Illuminate\Support\Facades\Storage;

/** Creates a report file for a business. Generation is synchronous (capped by `reports.max_rows`). */
class ReportService
{
    public function __construct(
        private readonly ReportBuilder $builder,
        private readonly ReportRenderer $renderer,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  list<int>|null  $bookIds  the books the caller may see (null = all)
     * @param  array<string, mixed>  $input  validated request input (type, format, filters, columns, pdf_settings)
     */
    public function create(Business $business, User $actor, ?Book $book, ?array $bookIds, array $input, ?string $ip = null): ReportRequest
    {
        $format = (string) ($input['format'] ?? 'pdf');

        $filter = EntryFilter::fromArray($input, $business);
        $data = $this->builder->build($business, $book, $bookIds, $filter, (string) $input['type'], array_values((array) ($input['columns'] ?? [])));

        $report = ReportRequest::create([
            'business_id' => $business->id,
            'book_id' => $book?->id,
            'created_by' => $actor->id,
            'type' => $input['type'],
            'format' => $format,
            'filters' => array_diff_key($input, array_flip(['type', 'format', 'book_id', 'pdf_settings', 'columns'])),
            'pdf_settings' => $input['pdf_settings'] ?? null,
            'status' => 'pending',
            'expires_at' => now()->addDays((int) config('reports.retention_days', 7)),
        ]);

        $relative = "reports/{$business->id}/{$report->ulid}.{$format}";
        Storage::disk('local')->makeDirectory("reports/{$business->id}");
        $full = Storage::disk('local')->path($relative);

        try {
            $this->renderer->render($data, $format, $full, (array) ($input['pdf_settings'] ?? []));
        } catch (\Throwable $e) {
            report($e);
            $report->update(['status' => 'failed', 'error' => 'The report could not be generated.']);

            throw new BusinessRuleException('report_failed', 'The report could not be generated. Please try again.');
        }

        $report->update(['status' => 'done', 'file_path' => $relative, 'file_size' => filesize($full) ?: 0, 'row_count' => count($data->rows)]);
        $this->audit->record('report.created', $actor, $business, ['type' => $report->type, 'format' => $format, 'rows' => count($data->rows)], $ip);

        return $report;
    }

    public function delete(ReportRequest $report): void
    {
        if ($report->file_path !== null) {
            Storage::disk('local')->delete($report->file_path);
        }

        $report->forceFill(['file_path' => null, 'status' => 'expired'])->save();
    }
}
