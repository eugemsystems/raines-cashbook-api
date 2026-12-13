<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reports\ReportRequest;
use App\Models\Book;
use App\Models\Business;
use App\Models\ReportRequest as ReportModel;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Reports\BusinessBackupService;
use App\Services\Reports\DetailedReport;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports and exports.
 */
class ReportsController extends Controller
{
    private const MIME = ['pdf' => 'application/pdf', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv; charset=UTF-8', 'zip' => 'application/zip'];

    public function __construct(private readonly BusinessAccess $access, private readonly ReportBuilder $builder, private readonly ReportService $reports) {}

    /** Live preview: the totals header and the rows, same filters as the entry list. */
    public function preview(ReportRequest $request, Business $business): JsonResponse
    {
        [$book, $bookIds] = $this->scope($request, $business, 'reports.view');
        $data = $this->builder->build($business, $book, $bookIds, EntryFilter::fromArray($request->validated(), $business), (string) $request->validated('type'), array_values((array) $request->validated('columns', [])));
        $limit = $request->validated('type') === 'all_entries' ? 200 : 2000;

        return response()->json(['data' => [
            'title' => $data->title, 'meta' => $data->meta, 'totals' => $data->totals, 'columns' => $data->columns,
            // Summaries are one row per day, category, contact or mode: enough for charts over several years.
            'rows' => array_slice($data->rows, 0, $limit), 'row_count' => count($data->rows), 'truncated' => count($data->rows) > $limit,
        ]]);
    }

    /** Month by month and day by day, with revenue, expenses, profit and categories. */
    public function detailed(Request $request, Business $business, DetailedReport $detailed): JsonResponse
    {
        $filters = $request->validate(['book_id' => ['required', 'string', 'max:40'], 'duration' => ['sometimes', 'string', 'max:20'], 'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date']]);
        abort_unless($this->access->can($request->user(), $business, 'reports.view'), 403, 'You do not have permission to do that.');
        $book = Book::query()->forBusiness($business)->where('ulid', $filters['book_id'])->first();
        abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);

        return response()->json(['data' => $detailed->build($business, $book, null, EntryFilter::fromArray($filters, $business))]);
    }

    public function store(ReportRequest $request, Business $business): JsonResponse
    {
        [$book, $bookIds] = $this->scope($request, $business, 'data.export');
        $report = $this->reports->create($business, $request->user(), $book, $bookIds, $request->validated(), $request->ip());

        return response()->json(['data' => $this->present($business, $report)], 201);
    }

    /** A portable zip of the business's data (CSV files), for the owner to keep. Needs `data.export`. */
    public function backup(Request $request, Business $business, BusinessBackupService $backups): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'data.export'), 403, 'You do not have permission to do that.');
        $report = $backups->create($business, $request->user(), $this->access->visibleBookIds($request->user(), $business), $request->ip());

        return response()->json(['data' => $this->present($business, $report)], 201);
    }

    public function index(Request $request, Business $business): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'reports.view'), 403, 'You do not have permission to do that.');

        $items = ReportModel::query()->forBusiness($business)->where('created_by', $request->user()->id)->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $items->map(fn (ReportModel $r): array => $this->present($business, $r))]);
    }

    public function show(Request $request, Business $business, string $report): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'data.export'), 403, 'You do not have permission to do that.');

        return response()->json(['data' => $this->present($business, $this->find($business, $report, $request->user()->id))]);
    }

    /** A signed, short-lived link: it can be opened by a browser without the API token. */
    public function download(Request $request, string $report): StreamedResponse
    {
        $model = ReportModel::query()->where('ulid', $report)->firstOrFail();

        abort_unless($model->status === 'done' && $model->file_path !== null && ($model->expires_at === null || $model->expires_at->isFuture()), 410, 'This report is no longer available. Create it again.');
        abort_unless(Storage::disk('local')->exists($model->file_path), 410, 'This report is no longer available. Create it again.');

        return Storage::disk('local')->download($model->file_path, str($model->type)->replace('_', '-')."-{$model->ulid}.{$model->format}", ['Content-Type' => self::MIME[$model->format]]);
    }

    /**
     * Resolves the optional book and the books the caller may see, and checks the capability for it.
     *
     * @return array{0: Book|null, 1: list<int>|null}
     */
    private function scope(ReportRequest $request, Business $business, string $capability): array
    {
        $user = $request->user();

        if (filled($request->input('book_id'))) {
            $book = Book::query()->forBusiness($business)->where('ulid', (string) $request->input('book_id'))->first();
            abort_if($book === null || ! $this->access->canAccessBook($user, $business, $book), 404);
            abort_unless($this->access->can($user, $business, $capability, $book), 403, 'You do not have permission to do that.');

            return [$book, null];
        }

        abort_unless($this->access->can($user, $business, $capability), 403, 'You do not have permission to do that.');

        return [null, $this->access->visibleBookIds($user, $business)];
    }

    private function find(Business $business, string $ulid, int $userId): ReportModel
    {
        return ReportModel::query()->forBusiness($business)->where('ulid', $ulid)->where('created_by', $userId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(Business $business, ReportModel $r): array
    {
        $ready = $r->status === 'done' && $r->expires_at?->isFuture() !== false;

        return [
            'id' => $r->ulid, 'type' => $r->type, 'format' => $r->format, 'status' => $ready ? 'done' : ($r->status === 'done' ? 'expired' : $r->status),
            'rows' => $r->row_count, 'size' => $r->file_size, 'created_at' => $r->created_at, 'expires_at' => $r->expires_at,
            'download_url' => $ready ? URL::temporarySignedRoute('api.v1.reports.download', now()->addMinutes((int) config('reports.link_minutes', 15)), ['report' => $r->ulid]) : null,
        ];
    }
}
