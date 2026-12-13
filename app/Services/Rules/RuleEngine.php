<?php

namespace App\Services\Rules;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\EntryRule;
use App\Models\MoneyAccount;
use App\Services\Cashbooks\EntryInputResolver;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Entry rules (docs §21.3): conditions on remarks, contact, account, type and amount; actions that fill category, contact,
 * payment mode, tax code and tags. The engine never touches the ledger itself: it returns the fields to fill in, in the same
 * shape EntryService accepts, so EntryService stays the only writer.
 *
 * @phpstan-type Facts array{remarks: string, amount_minor: int|null, account: string|null, contact: string|null, type: string}
 */
class RuleEngine
{
    public const FIELDS = [
        'remarks' => ['contains', 'starts_with', 'equals'],
        'contact' => ['is'],
        'account' => ['is'],
        'type' => ['is'],
        'amount' => ['between', 'equals'],
    ];

    public const ACTIONS = ['set_category', 'set_contact', 'set_payment_mode', 'set_tax_code', 'add_tag'];

    public const TRIGGERS = ['create', 'import', 'statement', 'recurring', 'inbox'];

    /** @var array<int, array<int, EntryRule>> */
    private array $cache = [];

    public function __construct(private readonly EntryInputResolver $resolve, private readonly AmountParser $parser) {}

    public function flush(?int $businessId = null): void
    {
        if ($businessId === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$businessId]);
        }
    }

    /** Maps an entry source to the rule trigger it belongs to; null = rules do not apply (transfers, duplicates). */
    public static function triggerFor(string $source): ?string
    {
        return match ($source) {
            'manual', 'api' => 'create',
            'import', 'statement', 'recurring', 'inbox' => $source,
            default => null,
        };
    }

    /**
     * Fills the empty reference fields of an entry about to be created.
     *
     * @param  array<string, mixed>  $data  EntryService::create input
     * @return array<string, mixed> the same data, with fields from matching rules added where the caller left them empty
     */
    public function fillCreate(Business $business, Book $book, array $data, string $source): array
    {
        $trigger = self::triggerFor($source);

        if ($trigger === null) {
            return $data;
        }

        $rules = $this->rules($business)->filter(fn (EntryRule $r): bool => ($r->book_id === null || $r->book_id === $book->id) && in_array($trigger, $r->apply_on, true));

        if ($rules->isEmpty()) {
            return $data;
        }

        $type = EntryType::fromKey((string) ($data['type'] ?? 'in'));
        $facts = $this->factsFromInput($business, $data);
        $current = [
            'category_id' => $data['category_id'] ?? null, 'contact_id' => $data['contact_id'] ?? (isset($data['contact']) ? 'inline' : null),
            'payment_mode_id' => $data['payment_mode_id'] ?? null, 'tax_code_id' => $data['tax_code_id'] ?? null, 'tag_ids' => (array) ($data['tag_ids'] ?? []),
        ];

        ['patch' => $patch, 'matched' => $matched] = $this->evaluate($business, $rules->values()->all(), $facts, $current, $type, false);

        $matched === [] || $this->recordMatches($matched);

        return $patch + $data;
    }

    /**
     * What the enabled rules would change on an existing entry.
     *
     * @param  array<int, EntryRule>  $rules
     * @return array{patch: array<string, mixed>, matched: array<int, EntryRule>}
     */
    public function patchFor(Business $business, Entry $entry, array $rules, bool $overwrite): array
    {
        $account = MoneyAccount::query()->forBusiness($business)->whereKey($entry->account_id)->first();
        $facts = [
            'remarks' => mb_strtolower((string) $entry->remarks),
            'amount_minor' => $entry->amount_minor,
            'account' => $account?->ulid,
            'contact' => $entry->contact_id === null ? null : Contact::query()->forBusiness($business)->whereKey($entry->contact_id)->value('ulid'),
            'type' => $entry->type->key(),
        ];
        $current = [
            'category_id' => $entry->category_id, 'contact_id' => $entry->contact_id, 'payment_mode_id' => $entry->payment_mode_id, 'tax_code_id' => $entry->tax_code_id,
            'tag_ids' => $entry->tags()->pluck('tags.ulid')->all(),
        ];

        return $this->evaluate($business, $rules, $facts, $current, $entry->type, $overwrite);
    }

    /**
     * Rule suggestions for a bank statement line (the matcher's rule-based stage): the first matching rule's fields.
     *
     * @return array{rule: string, category_id?: string, contact_id?: string, payment_mode_id?: string, tax_code_id?: string, tag_ids?: list<string>}|null
     */
    public function suggest(Business $business, ?Book $book, string $description, int $signedMinor, MoneyAccount $account, string $trigger = 'statement'): ?array
    {
        $type = $signedMinor >= 0 ? EntryType::CashIn : EntryType::CashOut;
        $rules = $this->rules($business)->filter(fn (EntryRule $r): bool => ($r->book_id === null || $r->book_id === $book?->id) && in_array($trigger, $r->apply_on, true));

        if ($rules->isEmpty()) {
            return null;
        }

        $facts = ['remarks' => mb_strtolower($description), 'amount_minor' => abs($signedMinor), 'account' => $account->ulid, 'contact' => null, 'type' => $type->key()];
        ['patch' => $patch, 'matched' => $matched] = $this->evaluate($business, $rules->values()->all(), $facts, ['category_id' => null, 'contact_id' => null, 'payment_mode_id' => null, 'tax_code_id' => null, 'tag_ids' => []], $type, false);

        return $matched === [] ? null : ['rule' => $matched[0]->ulid] + $patch;
    }

    /**
     * @param  array<int, EntryRule>  $rules  already sorted by priority
     * @param  Facts  $facts
     * @param  array<string, mixed>  $current
     * @return array{patch: array<string, mixed>, matched: array<int, EntryRule>}
     */
    private function evaluate(Business $business, array $rules, array $facts, array $current, EntryType $type, bool $overwrite): array
    {
        $patch = [];
        $matched = [];
        $filled = [];

        foreach ($rules as $rule) {
            if (! $this->matches($rule, $facts)) {
                continue;
            }

            $applied = false;

            foreach ($rule->actions as $action) {
                $field = $this->fieldOf($action['type']);

                if ($field === null) {
                    continue;
                }

                if ($field === 'tag_ids') {
                    $tags = array_values(array_unique([...($patch['tag_ids'] ?? $current['tag_ids']), (string) $action['value']]));

                    if (! $this->usable($business, $action, $type)) {
                        continue;
                    }

                    if ($tags !== ($patch['tag_ids'] ?? $current['tag_ids'])) {
                        $patch['tag_ids'] = $tags;
                        $applied = true;
                    }

                    continue;
                }

                $hasValue = ($current[$field] ?? null) !== null || isset($filled[$field]);

                if (($hasValue && ! $overwrite) || isset($filled[$field]) || ! $this->usable($business, $action, $type)) {
                    continue; // first matching rule wins per field; caller-supplied values are kept unless overwriting
                }

                $patch[$field] = (string) $action['value'];
                $filled[$field] = true;
                $applied = true;
            }

            if ($applied) {
                $matched[] = $rule;
            }

            if ($rule->stop_on_match && $applied) {
                break;
            }
        }

        return ['patch' => $patch, 'matched' => $matched];
    }

    private function fieldOf(string $action): ?string
    {
        return match ($action) {
            'set_category' => 'category_id', 'set_contact' => 'contact_id', 'set_payment_mode' => 'payment_mode_id',
            'set_tax_code' => 'tax_code_id', 'add_tag' => 'tag_ids', default => null,
        };
    }

    /** A rule can outlive what it points at (archived category, wrong direction): skip such actions instead of failing the entry. */
    /** @param array{type: string, value: mixed} $action */
    private function usable(Business $business, array $action, EntryType $type): bool
    {
        $value = (string) $action['value'];

        try {
            match ($action['type']) {
                'set_category' => $this->resolve->category($business, $value, $type),
                'set_contact' => $this->resolve->contact($business, $value, null) ?? throw new BusinessRuleException('x', 'x'),
                'set_payment_mode' => $this->resolve->paymentMode($business, $value),
                'set_tax_code' => $this->resolve->taxCode($business, $value),
                'add_tag' => $this->resolve->tagIds($business, [$value]),
                default => throw new BusinessRuleException('x', 'x'),
            };
        } catch (ValidationException|BusinessRuleException) {
            return false;
        }

        return true;
    }

    /** @param Facts $facts */
    public function matches(EntryRule $rule, array $facts): bool
    {
        if ($rule->conditions === []) {
            return false; // a rule with no condition would match everything; refuse
        }

        foreach ($rule->conditions as $c) {
            $v = $c['value'] ?? null;
            $ok = match ($c['field'].'.'.$c['op']) {
                'remarks.contains' => str_contains($facts['remarks'], mb_strtolower((string) $v)),
                'remarks.starts_with' => str_starts_with($facts['remarks'], mb_strtolower((string) $v)),
                'remarks.equals' => $facts['remarks'] === mb_strtolower(trim((string) $v)),
                'contact.is' => $facts['contact'] !== null && $facts['contact'] === (string) $v,
                'account.is' => $facts['account'] !== null && $facts['account'] === (string) $v,
                'type.is' => $facts['type'] === (string) $v,
                'amount.equals' => $facts['amount_minor'] !== null && $facts['amount_minor'] === (int) $v,
                'amount.between' => $facts['amount_minor'] !== null
                    && (! isset($v['min']) || $facts['amount_minor'] >= (int) $v['min'])
                    && (! isset($v['max']) || $facts['amount_minor'] <= (int) $v['max']),
                default => false,
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Facts
     */
    private function factsFromInput(Business $business, array $data): array
    {
        try {
            $account = $this->resolve->account($business, isset($data['account_id']) ? (string) $data['account_id'] : null); // no account given = the default one
        } catch (ValidationException|BusinessRuleException) {
            $account = null;
        }

        $accountUlid = $account?->ulid;
        $minor = null;

        if ($account !== null && isset($data['amount'])) {
            try {
                $minor = $this->parser->parse((string) $data['amount'], Currency::of($account->currency));
            } catch (\Throwable) {
                $minor = null;
            }
        }

        return [
            'remarks' => mb_strtolower((string) ($data['remarks'] ?? '')), 'amount_minor' => $minor, 'account' => $accountUlid,
            'contact' => isset($data['contact_id']) ? (string) $data['contact_id'] : null, 'type' => (string) ($data['type'] ?? ''),
        ];
    }

    /** @param array<int, EntryRule> $matched */
    private function recordMatches(array $matched): void
    {
        foreach ($matched as $rule) {
            EntryRule::query()->whereKey($rule->id)->update(['match_count' => $rule->match_count + 1, 'last_matched_at' => now()]);
            $rule->match_count++;
        }
    }

    /** @return Collection<int, EntryRule> */
    private function rules(Business $business): Collection
    {
        return collect($this->cache[$business->id] ??= EntryRule::query()->forBusiness($business)->where('enabled', true)->orderBy('priority')->orderBy('id')->get()->values()->all());
    }
}
