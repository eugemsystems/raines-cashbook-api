<?php

namespace App\Services\Reports;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Budget;
use App\Models\Business;
use App\Models\CashUp;
use App\Models\Category;
use App\Models\Contact;
use App\Models\CreditRecord;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\Product;
use App\Models\ReportRequest;
use App\Models\SalesDocument;
use App\Models\StockMove;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\CsvSafe;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * "Backup" of one business as a zip of CSV files plus a small JSON description: books, money accounts, contacts,
 * categories, payment modes and every entry (all of them, no row cap). Scoped to the books the caller may see.
 * It is a portable copy for the owner, not a restore image: restoring a database is an operator task (docs/RUNBOOKS.md).
 */
class BusinessBackupService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param list<int>|null $bookIds books the caller may see (null = all) */
    public function create(Business $business, User $actor, ?array $bookIds, ?string $ip = null): ReportRequest
    {
        $report = ReportRequest::create([
            'business_id' => $business->id, 'created_by' => $actor->id, 'type' => 'backup', 'format' => 'zip', 'status' => 'pending',
            'expires_at' => now()->addDays((int) config('reports.retention_days', 7)),
        ]);

        $relative = "reports/{$business->id}/{$report->ulid}.zip";
        Storage::disk('local')->makeDirectory("reports/{$business->id}");
        $full = Storage::disk('local')->path($relative);
        $tmp = [];

        try {
            $zip = new ZipArchive;
            $zip->open($full, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || throw new BusinessRuleException('backup_failed', 'The backup could not be created.');

            $counts = [];
            $counts['books'] = $this->file($zip, $tmp, 'books.csv', ['id', 'name', 'description', 'archived'], Book::query()->forBusiness($business)->when($bookIds !== null, fn ($q) => $q->whereIn('id', $bookIds ?? []))->orderBy('id')->cursor(), fn (Book $b): array => [$b->ulid, $b->name, $b->description, $b->archived_at === null ? 'no' : 'yes']);
            $counts['accounts'] = $this->file($zip, $tmp, 'accounts.csv', ['id', 'name', 'kind', 'currency', 'opening_balance', 'archived'], MoneyAccount::query()->forBusiness($business)->orderBy('id')->cursor(), fn (MoneyAccount $a): array => [$a->ulid, $a->name, $a->kind, $a->currency, Money::of($a->opening_balance_minor, $a->currency)->toDecimalString(), $a->archived_at === null ? 'no' : 'yes']);
            $counts['contacts'] = $this->file($zip, $tmp, 'contacts.csv', ['id', 'name', 'phone', 'type'], Contact::query()->forBusiness($business)->orderBy('id')->cursor(), fn (Contact $c): array => [$c->ulid, $c->name, $c->phone_e164, $c->type]);
            // Credit is a business-wide total, so someone limited to certain books does not get it.
            if ($bookIds === null) {
                $counts['credit'] = $this->file($zip, $tmp, 'credit.csv', ['id', 'contact', 'side', 'kind', 'amount', 'currency', 'date', 'due', 'note'], CreditRecord::query()->forBusiness($business)->with(['contact', 'entry'])->orderBy('id')->lazyById(1000), fn (CreditRecord $r): array => [
                    $r->ulid, $r->contact->name ?? '', $r->side === 'receivable' ? 'owed_to_us' : 'we_owe', $r->kind,
                    Money::of($r->countedMinor(), $r->currency)->toDecimalString(), $r->currency, $r->happened_on->toDateString(), $r->due_on?->toDateString(), $r->note,
                ]);
                $counts['products'] = $this->file($zip, $tmp, 'products.csv', ['id', 'name', 'sku', 'unit', 'price', 'average_cost', 'on_hand', 'low_at', 'currency', 'archived'], Product::query()->forBusiness($business)->orderBy('id')->lazyById(500), function (Product $p) use ($business): array {
                    $money = fn (int $minor): string => Money::of($minor, $business->currency)->toDecimalString();
                    $held = (int) StockMove::query()->where('product_id', $p->id)->sum('qty_milli');

                    return [$p->ulid, $p->name, $p->sku, $p->unit, $money($p->price_minor), $money($p->avg_cost_minor), $held / 1000, $p->low_at_milli === null ? '' : $p->low_at_milli / 1000, $business->currency, $p->archived_at ? 'yes' : 'no'];
                });
                $counts['stock_movements'] = $this->file($zip, $tmp, 'stock_movements.csv', ['id', 'product', 'kind', 'quantity', 'unit_price', 'unit_cost', 'date', 'note'], StockMove::query()->forBusiness($business)->with('product')->orderBy('id')->lazyById(500), fn (StockMove $m): array => [
                    $m->ulid, $m->product->name ?? '', $m->kind, $m->qty_milli / 1000,
                    $m->unit_price_minor === null ? '' : Money::of($m->unit_price_minor, $business->currency)->toDecimalString(),
                    $m->unit_cost_minor === null ? '' : Money::of($m->unit_cost_minor, $business->currency)->toDecimalString(), $m->happened_on->toDateString(), $m->note,
                ]);
                $counts['budgets'] = $this->file($zip, $tmp, 'budgets.csv', ['id', 'category', 'monthly_limit', 'warn_at_percent', 'currency'], Budget::query()->forBusiness($business)->with('category')->orderBy('id')->lazyById(500), fn (Budget $b): array => [
                    $b->ulid, $b->category->name ?? '', Money::of($b->amount_minor, $business->currency)->toDecimalString(), $b->warn_at, $business->currency,
                ]);
                $counts['invoices_and_quotes'] = $this->file($zip, $tmp, 'invoices_and_quotes.csv', ['id', 'number', 'status', 'contact', 'date', 'due', 'subtotal', 'tax', 'total', 'currency', 'lines'], SalesDocument::query()->forBusiness($business)->with('contact')->orderBy('id')->lazyById(500), fn (SalesDocument $d): array => [
                    $d->ulid, $d->number(), $d->status, $d->contact->name ?? '', $d->issue_date->toDateString(), $d->due_date?->toDateString(),
                    Money::of($d->subtotal_minor, $d->currency)->toDecimalString(), Money::of($d->tax_minor, $d->currency)->toDecimalString(), Money::of($d->total_minor, $d->currency)->toDecimalString(), $d->currency,
                    implode('; ', array_map(fn (array $l): string => "{$l['quantity']} x {$l['description']}", $d->items)),
                ]);
            }

            $cashUps = CashUp::query()->forBusiness($business)->when($bookIds !== null, fn ($q) => $q->whereIn('book_id', $bookIds ?? []))->with('book')->orderBy('id')->lazyById(500);
            $counts['cash_ups'] = $this->file($zip, $tmp, 'cash_ups.csv', ['id', 'book', 'day', 'opening', 'cash_in', 'cash_out', 'expected', 'counted', 'difference', 'collected', 'collected_by', 'left_in_till', 'currency', 'note'], $cashUps, function (CashUp $c): array {
                $money = fn (int $minor): string => Money::of($minor, $c->currency)->toDecimalString();

                return [$c->ulid, $c->book->name ?? '', $c->day->toDateString(), $money($c->opening_minor), $money($c->cash_in_minor), $money($c->cash_out_minor), $money($c->expectedMinor()), $money($c->counted_minor), $money($c->differenceMinor()), $money($c->collected_minor), $c->collected_by, $money($c->closingMinor()), $c->currency, $c->note];
            });

            $counts['categories'] = $this->file($zip, $tmp, 'categories.csv', ['id', 'name', 'kind', 'archived'], Category::query()->forBusiness($business)->orderBy('id')->cursor(), fn (Category $c): array => [$c->ulid, $c->name, $c->kind, $c->archived_at === null ? 'no' : 'yes']);
            $counts['payment_modes'] = $this->file($zip, $tmp, 'payment_modes.csv', ['id', 'name', 'archived'], PaymentMode::query()->forBusiness($business)->orderBy('id')->cursor(), fn (PaymentMode $p): array => [$p->ulid, $p->name, $p->archived_at === null ? 'no' : 'yes']);

            $entries = Entry::query()->forBusiness($business)->when($bookIds !== null, fn ($q) => $q->whereIn('book_id', $bookIds ?? []))->with(['book', 'account', 'contact', 'category', 'paymentMode'])->orderBy('id')->lazyById(1000);
            $counts['entries'] = $this->file($zip, $tmp, 'entries.csv', ['id', 'date', 'type', 'amount', 'currency', 'book', 'account', 'contact', 'category', 'payment_mode', 'remarks', 'transfer'], $entries, fn (Entry $e): array => [
                $e->ulid, $e->entry_at->setTimezone($business->timezone)->format('Y-m-d H:i'), $e->type->key() === 'in' ? 'cash_in' : 'cash_out',
                Money::of($e->amount_minor, $e->currency)->toDecimalString(), $e->currency, $e->book->name, $e->account->name,
                $e->contact->name ?? '', $e->category->name ?? '', $e->paymentMode->name ?? '', $e->remarks, $e->is_transfer ? 'yes' : 'no',
            ]);

            $zip->addFromString('README.json', (string) json_encode(['business' => $business->name, 'currency' => $business->currency, 'timezone' => $business->timezone, 'exported_at' => now()->toIso8601String(), 'files' => $counts, 'note' => 'Amounts are in major units. Text cells that could be read as spreadsheet formulas are prefixed with an apostrophe.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->close();
        } catch (\Throwable $e) {
            report($e);
            $report->update(['status' => 'failed', 'error' => 'The backup could not be created.']);

            throw $e instanceof BusinessRuleException ? $e : new BusinessRuleException('backup_failed', 'The backup could not be created. Please try again.');
        } finally {
            foreach ($tmp as $file) {
                @unlink($file);
            }
        }

        $report->update(['status' => 'done', 'file_path' => $relative, 'file_size' => filesize($full) ?: 0, 'row_count' => $counts['entries']]);
        $this->audit->record('business.backup.created', $actor, $business, ['entries' => $counts['entries']], $ip);

        return $report;
    }

    /**
     * Streams one CSV into the zip (the zip reads the temp file when it closes, so it is kept until then).
     *
     * @param  list<string>  $tmp  temp files to delete afterwards
     * @param  list<string>  $header
     * @param  iterable<mixed>  $rows
     * @param  callable(mixed): list<mixed>  $map
     */
    private function file(ZipArchive $zip, array &$tmp, string $name, array $header, iterable $rows, callable $map): int
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'bk');
        $tmp[] = $path;
        $h = fopen($path, 'wb') ?: throw new BusinessRuleException('backup_failed', 'The backup could not be created.');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $header, ',', '"', '\\');
        $n = 0;

        foreach ($rows as $row) {
            fputcsv($h, array_map(fn ($v): string => is_string($v) ? CsvSafe::cell($v) : (string) $v, $map($row)), ',', '"', '\\');
            $n++;
        }

        fclose($h);
        $zip->addFile($path, $name);

        return $n;
    }
}
