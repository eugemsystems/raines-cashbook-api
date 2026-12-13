<?php

namespace App\Services\Cashbooks;

use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\Tag;
use App\Models\TaxCode;
use App\Models\User;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds the filtered entries query. Always scoped to the business AND the book;
 * public ids in the filter are resolved against the same business, so a foreign id
 * simply matches nothing.
 */
class EntryQuery
{
    /**
     * @return Builder<Entry>
     */
    public function for(Business $business, Book $book, EntryFilter $filter): Builder
    {
        $query = Entry::query()->forBusiness($business)->where('entries.book_id', $book->id);

        return $this->apply($query, $business, $filter);
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function apply(Builder $query, Business $business, EntryFilter $filter): Builder
    {
        if ($filter->from !== null) {
            $query->where('entries.entry_at', '>=', $filter->from);
        }

        if ($filter->to !== null) {
            $query->where('entries.entry_at', '<=', $filter->to);
        }

        if ($filter->types !== [] && count($filter->types) < 2) {
            $query->where('entries.type', $filter->types[0] === 'in' ? 1 : 2);
        }

        if (! $filter->includeTransfers) {
            $query->where('entries.is_transfer', false);
        }

        if ($filter->currency !== null) {
            $query->where('entries.currency', $filter->currency);
        }

        $this->ids($query, 'contact_id', Contact::query()->forBusiness($business), $filter->contacts);
        $this->ids($query, 'payment_mode_id', PaymentMode::query()->forBusiness($business), $filter->paymentModes);
        $this->ids($query, 'account_id', MoneyAccount::query()->forBusiness($business), $filter->accounts);
        $this->ids($query, 'tax_code_id', TaxCode::query()->forBusiness($business), $filter->taxCodes);

        if ($filter->members !== []) {
            $query->whereIn('entries.created_by', User::query()->whereIn('ulid', $filter->members)->select('id'));
        }

        if ($filter->categories !== []) {
            $real = array_values(array_diff($filter->categories, ['none']));
            $query->where(function (Builder $q) use ($filter, $real, $business): void {
                if (in_array('none', $filter->categories, true)) {
                    $q->orWhereNull('entries.category_id');
                }

                if ($real !== []) {
                    $q->orWhereIn('entries.category_id', Category::query()->forBusiness($business)->whereIn('ulid', $real)->select('id'));
                }
            });
        }

        if ($filter->tags !== []) {
            $tagIds = Tag::query()->forBusiness($business)->whereIn('ulid', $filter->tags)->select('id');
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('entry_tag')
                ->whereColumn('entry_tag.entry_id', 'entries.id')->whereIn('entry_tag.tag_id', $tagIds));
        }

        if ($filter->custom !== []) {
            $this->custom($query, $business, $filter->custom);
        }

        if ($filter->amountMin !== null) {
            $query->where('entries.amount_minor', '>=', $filter->amountMin);
        }

        if ($filter->amountMax !== null) {
            $query->where('entries.amount_minor', '<=', $filter->amountMax);
        }

        if ($filter->q !== null) {
            $this->search($query, $business, $filter->q);
        }

        return $query;
    }

    /**
     * Stable ordering: the requested column, then id, so cursor pagination never skips or repeats rows.
     *
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function ordered(Builder $query, EntryFilter $filter): Builder
    {
        $column = $filter->sort === 'amount' ? 'entries.amount_minor' : 'entries.entry_at';

        $direction = $filter->direction === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $direction)->orderBy('entries.id', $direction);
    }

    /**
     * @param  Builder<Entry>  $query
     * @param  Builder<covariant Model>  $related  the referenced table, already limited to this business
     * @param  list<string>  $ulids
     */
    private function ids(Builder $query, string $column, Builder $related, array $ulids): void
    {
        if ($ulids === []) {
            return;
        }

        $query->whereIn("entries.{$column}", $related->whereIn('ulid', $ulids)->select('id'));
    }

    /**
     * Custom field values: text matches part of the value (any case), yes/no matches ticked or not,
     * the other kinds match the value exactly. A field that is not this business's matches nothing.
     *
     * @param  Builder<Entry>  $query
     * @param  array<string, string>  $values
     */
    private function custom(Builder $query, Business $business, array $values): void
    {
        $fields = CustomField::query()->forBusiness($business)->whereIn('ulid', array_keys($values))->get()->keyBy('ulid');

        foreach ($values as $ulid => $value) {
            $field = $fields->get($ulid);

            if ($field === null || preg_match('/^[a-z0-9]+$/', (string) $ulid) !== 1) {
                $query->whereRaw('1 = 0');

                continue;
            }

            $path = "entries.custom->{$ulid}";

            match ($field->type) {
                'checkbox' => in_array(strtolower($value), ['1', 'true', 'yes'], true)
                    ? $query->where($path, true)
                    : $query->where(fn (Builder $q) => $q->whereNull($path)->orWhere($path, false)),
                'text' => $query->whereLike($path, '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%'),
                'number' => is_numeric($value) ? $query->where($path, $value + 0) : $query->whereRaw('1 = 0'),
                default => $query->where($path, $value),
            };
        }
    }

    /**
     * Free text matches remarks (case-insensitive); a number also matches the exact amount.
     *
     * @param  Builder<Entry>  $query
     */
    private function search(Builder $query, Business $business, string $q): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';
        $amount = preg_match('/^[\d.,\s]+$/', $q) === 1 ? (new AmountParser)->tryParse($q, Currency::of($business->currency)) : null;

        $query->where(function (Builder $w) use ($like, $amount): void {
            $w->whereRaw("lower(entries.remarks) like ? escape '\\'", [$like]);

            if ($amount !== null) {
                $w->orWhere('entries.amount_minor', $amount);
            }
        });
    }
}
