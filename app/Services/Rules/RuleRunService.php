<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\EntryRule;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\RuleRun;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Cashbooks\EntryService;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** "Apply this rule to existing entries": preview, apply (remembering the old values) and undo. */
class RuleRunService
{
    public const LIMIT = 5000;

    public function __construct(private readonly RuleEngine $engine, private readonly EntryService $entries) {}

    /** @return array{would_change: int, scanned: int, sample: list<array<string, mixed>>} */
    public function preview(Business $business, EntryRule $rule, bool $overwrite): array
    {
        $changes = $this->collect($business, $rule, $overwrite);

        return [
            'would_change' => count($changes), 'scanned' => $changes === [] ? 0 : min(self::LIMIT, Entry::query()->forBusiness($business)->count()),
            'sample' => array_map(fn (array $c): array => ['entry' => $c['entry']->ulid, 'remarks' => $c['entry']->remarks, 'set' => $c['patch']], array_slice($changes, 0, 10)),
        ];
    }

    public function apply(Business $business, User $actor, EntryRule $rule, bool $overwrite, ?string $ip): RuleRun
    {
        $undo = [];

        foreach ($this->collect($business, $rule, $overwrite) as $c) {
            /** @var Entry $entry */
            $entry = $c['entry'];
            $before = $this->snapshotOf($entry, array_keys($c['patch']));

            try {
                $this->entries->update($business, $actor, $entry, $c['patch'] + $this->amountParams($entry, array_keys($c['patch'])), $entry->version, $ip);
                $undo[$entry->ulid] = $before;
            } catch (ValidationException|BusinessRuleException|HttpExceptionInterface) {
                // locked period, reconciled, archived book...: leave that entry alone
            }
        }

        return RuleRun::create(['business_id' => $business->id, 'rule_id' => $rule->id, 'user_id' => $actor->id, 'status' => 'applied', 'changed_count' => count($undo), 'changes' => $undo]);
    }

    public function undo(Business $business, User $actor, RuleRun $run, ?string $ip): RuleRun
    {
        if ($run->status !== 'applied') {
            throw new BusinessRuleException('already_undone', 'That run was already undone.');
        }

        $restored = 0;

        foreach (Entry::query()->forBusiness($business)->whereIn('ulid', array_keys($run->changes))->get() as $entry) {
            try {
                $this->entries->update($business, $actor, $entry, $run->changes[$entry->ulid], $entry->version, $ip);
                $restored++;
            } catch (ValidationException|BusinessRuleException|HttpExceptionInterface) {
                // changed or locked since: keep as is
            }
        }

        $run->update(['status' => 'undone', 'undone_at' => now(), 'changed_count' => $restored]);

        return $run;
    }

    /** @return list<array{entry: Entry, patch: array<string, mixed>}> */
    private function collect(Business $business, EntryRule $rule, bool $overwrite): array
    {
        $out = [];
        $q = Entry::query()->forBusiness($business)->whereNull('reconciliation_id')->where('is_transfer', false)->whereNull('transfer_id')
            ->when($rule->book_id !== null, fn ($w) => $w->where('book_id', $rule->book_id))->orderByDesc('id')->limit(self::LIMIT);

        foreach ($q->get() as $entry) {
            $result = $this->engine->patchFor($business, $entry, [$rule], $overwrite);

            if ($result['patch'] !== []) {
                $out[] = ['entry' => $entry, 'patch' => $result['patch']];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed> values in the shape EntryService::update takes
     */
    private function snapshotOf(Entry $entry, array $fields): array
    {
        $out = [];
        $lookups = ['category_id' => Category::class, 'contact_id' => Contact::class, 'payment_mode_id' => PaymentMode::class, 'tax_code_id' => TaxCode::class];

        foreach ($fields as $f) {
            if ($f === 'tag_ids') {
                $out['tag_ids'] = $entry->tags()->pluck('tags.ulid')->all();
            } elseif (isset($lookups[$f])) {
                $id = $entry->{$f};
                $out[$f] = $id === null ? null : $lookups[$f]::query()->whereKey($id)->value('ulid');
            }
        }

        return $out + $this->amountParams($entry, $fields);
    }

    /**
     * Changing the tax code means sending the amount again; the gross amount stays, only the tax split changes.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function amountParams(Entry $entry, array $fields): array
    {
        if (! in_array('tax_code_id', $fields, true)) {
            return [];
        }

        $account = MoneyAccount::query()->whereKey($entry->account_id)->first();

        return ['amount' => (new Money($entry->amount_minor, Currency::of((string) $account?->currency)))->toDecimalString(), 'amount_includes_tax' => true];
    }
}
