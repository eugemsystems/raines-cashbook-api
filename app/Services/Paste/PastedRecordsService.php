<?php

namespace App\Services\Paste;

use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;
use App\Services\Cashbooks\EntryService;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PastedRecordsService
{
    public const MAX_ROWS = 300;

    public function __construct(private readonly PastedTextParser $parser, private readonly FreeAiReader $ai, private readonly EntryService $entries) {}

    /** @return array<string, mixed> rows to review; nothing is saved */
    public function preview(Business $business, Book $book, string $text, string $date, bool $useAi): array
    {
        $read = $this->parser->parse($text);
        $rows = $read['rows'];
        $reader = 'rules';
        $notice = null;

        if ($useAi) {
            try {
                $aiRows = $this->ai->read($text);
                $passes = fn (array $r): int => count(array_filter($this->parser->check($r, $read['totals']), fn (array $c): bool => $c['ok']));

                // The totals written in the text decide: AI is not used when it matches fewer of them than the rules do.
                if ($passes($aiRows) >= $passes($rows)) {
                    [$rows, $reader] = [$aiRows, 'ai'];
                } else {
                    $notice = 'The AI reading did not match your totals as well, so the standard reading is shown.';
                }
            } catch (RuntimeException $e) {
                $notice = $e->getMessage().' The standard reading is shown.';
            }
        }

        $day = Entry::query()->forBusiness($business)->where('book_id', $book->id)
            ->whereBetween('entry_at', [now()->parse($date, $business->timezone)->startOfDay()->utc(), now()->parse($date, $business->timezone)->endOfDay()->utc()])
            ->get(['type', 'amount_minor', 'remarks']);
        $seen = $day->countBy(fn (Entry $e): string => $e->type->key().'|'.$e->amount_minor.'|'.mb_strtolower((string) $e->remarks))->all();

        $rows = array_map(function (array $row) use (&$seen, $business): array {
            $key = $row['type'].'|'.Money::fromDecimal($row['amount'], $business->currency)->amountMinor.'|'.mb_strtolower($row['remarks']);
            $duplicate = ($seen[$key] ?? 0) > 0;
            $duplicate && $seen[$key]--;

            return $row + ['duplicate' => $duplicate];
        }, $rows);

        return ['rows' => array_slice($rows, 0, self::MAX_ROWS), 'checks' => $this->parser->check($rows, $read['totals']), 'warnings' => $read['warnings'], 'reader' => $reader, 'notice' => $notice];
    }

    /**
     * Saves the reviewed rows, all or none.
     *
     * @param  list<array{type: string, amount: string, remarks?: string|null, category?: string|null}>  $rows
     */
    public function save(Business $business, User $actor, Book $book, string $date, array $rows, bool $mayCreateCategories, ?string $ip): int
    {
        return DB::transaction(function () use ($business, $actor, $book, $date, $rows, $mayCreateCategories, $ip): int {
            $at = now()->parse($date, $business->timezone)->setTime(12, 0);

            foreach (array_values($rows) as $i => $row) {
                $this->entries->create($business, $actor, $book, [
                    'type' => $row['type'],
                    'amount' => $row['amount'],
                    'remarks' => $row['remarks'] ?? null,
                    'entry_at' => $at->copy()->addSeconds($i)->format('Y-m-d H:i:s'),
                    'category_id' => $this->categoryId($business, trim((string) ($row['category'] ?? '')), $row['type'], $mayCreateCategories),
                ], $ip, 'paste');
            }

            return count($rows);
        });
    }

    private function categoryId(Business $business, string $name, string $type, bool $mayCreate): ?string
    {
        if ($name === '') {
            return null;
        }

        $existing = Category::query()->forBusiness($business)->whereNull('archived_at')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($existing !== null) {
            return in_array($existing->kind, ['both', $type], true) ? $existing->ulid : null;
        }

        return $mayCreate ? Category::create(['business_id' => $business->id, 'name' => $name, 'kind' => 'both'])->refresh()->ulid : null;
    }
}
