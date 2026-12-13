<?php

namespace App\Services\Ai;

use App\Enums\EntryType;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Rules\RuleEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Suggests a category (and tax code / contact when a rule knows them) for a description. Order of precedence (docs §21.6):
 * entry rules, then what this business did before with the same contact or remark, then the model for what is left.
 * The model only sees the description (cut short), the direction and the business's category names.
 *
 * @phpstan-type Item array{description: string, type: string, amount_minor?: int|null, contact_id?: string|null}
 */
class CategorySuggester
{
    public function __construct(private readonly RuleEngine $rules, private readonly AiGateway $ai) {}

    /**
     * @param  list<Item>  $items
     * @return list<array<string, mixed>> one result per item, in order
     */
    public function suggest(Business $business, ?User $user, array $items): array
    {
        $account = MoneyAccount::query()->forBusiness($business)->orderByDesc('is_default')->orderBy('id')->first();
        $categories = Category::query()->forBusiness($business)->whereNull('archived_at')->orderBy('name')->limit(150)->get();
        $results = [];
        $pending = [];

        foreach ($items as $i => $item) {
            $type = EntryType::fromKey($item['type']);
            $text = mb_substr(trim($item['description']), 0, (int) config('coach.text_cap', 200));
            $hash = $this->hash($business, $type, $text);
            $found = $this->fromRules($business, $item, $type, $account) ?? $this->fromHistory($business, $type, $text, $item['contact_id'] ?? null, $categories);

            if ($found === null && ($cached = Cache::get("ai:cat:$hash")) !== null) {
                $found = $cached + ['source' => 'ai'];
                $this->ai->recordCached($business, $user, 'category');
            }

            $results[$i] = ['index' => $i, 'text' => $text, 'type' => $type, 'hash' => $hash, 'found' => $found];
            $found === null && $pending[] = $i;
        }

        $pending === [] || $this->askModel($business, $user, $categories, $results, $pending);

        $out = [];

        foreach ($results as $r) {
            $found = $r['found'];
            $suggestion = $found === null ? ['category_id' => null] : array_diff_key($found, ['confidence' => 1, 'reason' => 1, 'source' => 1]);
            $row = EntrySuggestion::create([
                'business_id' => $business->id, 'kind' => 'category', 'input_hash' => $r['hash'], 'input' => $r['text'], 'suggestion' => $suggestion,
                'confidence' => $found['confidence'] ?? 0, 'source' => $found['source'] ?? 'none', 'status' => 'pending',
            ]);
            $out[] = ['index' => $r['index'], 'suggestion_id' => $row->ulid, 'category_id' => $suggestion['category_id'] ?? null, 'tax_code_id' => $suggestion['tax_code_id'] ?? null, 'contact_id' => $suggestion['contact_id'] ?? null,
                'confidence' => (float) ($found['confidence'] ?? 0), 'source' => $found['source'] ?? 'none', 'reason' => $found['reason'] ?? 'No suggestion.'];
        }

        return $out;
    }

    /**
     * @param  Item  $item
     * @return array{category_id: string, tax_code_id: string|null, contact_id: string|null, confidence: float, reason: string, source: string}|null
     */
    private function fromRules(Business $business, array $item, EntryType $type, ?MoneyAccount $account): ?array
    {
        if ($account === null) {
            return null;
        }

        $minor = max(1, (int) ($item['amount_minor'] ?? 0)) * ($type === EntryType::CashIn ? 1 : -1);

        foreach (['create', 'statement'] as $trigger) {
            $hit = $this->rules->suggest($business, null, $item['description'], $minor, $account, $trigger);

            if ($hit !== null && isset($hit['category_id'])) {
                return ['category_id' => $hit['category_id'], 'tax_code_id' => $hit['tax_code_id'] ?? null, 'contact_id' => $hit['contact_id'] ?? null, 'confidence' => 0.95, 'reason' => 'Matched one of your rules.', 'source' => 'rules'];
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return array{category_id: string, confidence: float, reason: string, source: string}|null
     */
    private function fromHistory(Business $business, EntryType $type, string $text, ?string $contactUlid, $categories): ?array
    {
        $q = Entry::query()->forBusiness($business)->where('type', $type->value)->whereNotNull('category_id')->where('is_transfer', false);
        $contactId = $contactUlid === null ? null : Contact::query()->forBusiness($business)->where('ulid', $contactUlid)->value('id');

        if ($contactId !== null) {
            $q->where('contact_id', $contactId);
        } elseif ($text !== '') {
            $q->whereRaw('lower(remarks) = ?', [mb_strtolower($text)]);
        } else {
            return null;
        }

        $counts = $q->limit(200)->pluck('category_id')->countBy();
        $total = $counts->sum();

        if ($total < 2) {
            return null;
        }

        $top = $counts->sortDesc()->keys()->first();
        $category = $categories->firstWhere('id', $top) ?? Category::query()->forBusiness($business)->whereNull('archived_at')->whereKey($top)->first();

        if ($category === null || ($category->kind !== 'both' && $category->kind !== $type->key())) {
            return null;
        }

        $share = $counts[$top] / $total;

        return ['category_id' => $category->ulid, 'confidence' => round(min(0.9, 0.5 + 0.1 * $counts[$top]) * $share, 3), 'reason' => "You filed {$counts[$top]} of {$total} similar entries under {$category->name}.", 'source' => 'history'];
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @param  array<int, array<string, mixed>>  $results
     * @param  list<int>  $pending
     */
    private function askModel(Business $business, ?User $user, $categories, array &$results, array $pending): void
    {
        $tokens = [];

        foreach ($categories as $n => $c) {
            $tokens['c'.($n + 1)] = $c;
        }

        if ($tokens === []) {
            return;
        }

        $list = [];

        foreach ($tokens as $t => $c) {
            $list[] = ['id' => $t, 'name' => $c->name, 'for' => $c->kind];
        }

        $lines = [];

        foreach ($pending as $i) {
            $lines[] = ['i' => $i, 'text' => $results[$i]['text'], 'direction' => $results[$i]['type'] === EntryType::CashIn ? 'in' : 'out'];
        }

        try {
            $answer = $this->ai->structured(
                $business, $user, 'category',
                'You file bookkeeping entries. For each line choose the single best category id from the list, or null when unsure, with a confidence between 0 and 1 and a short reason.',
                [['type' => 'text', 'text' => json_encode(['categories' => $list, 'lines' => $lines], JSON_UNESCAPED_UNICODE)]],
                ['type' => 'object', 'properties' => ['results' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'i' => ['type' => 'integer'], 'category' => ['type' => ['string', 'null']], 'confidence' => ['type' => 'number'], 'reason' => ['type' => 'string'],
                ], 'required' => ['i', 'category', 'confidence']]]], 'required' => ['results']],
            );
        } catch (AiUnavailable) {
            return;
        }

        foreach ((array) ($answer['results'] ?? []) as $row) {
            $i = (int) ($row['i'] ?? -1);
            $category = $tokens[(string) ($row['category'] ?? '')] ?? null;

            if (! in_array($i, $pending, true) || $category === null) {
                continue;
            }

            $type = $results[$i]['type'];

            if ($category->kind !== 'both' && $category->kind !== $type->key()) {
                continue; // a category for the wrong direction is never offered
            }

            $found = ['category_id' => $category->ulid, 'confidence' => round(max(0.0, min(1.0, (float) ($row['confidence'] ?? 0))), 3), 'reason' => mb_substr((string) ($row['reason'] ?? 'Suggested by the assistant.'), 0, 200), 'source' => 'ai'];
            $results[$i]['found'] = $found;
            Cache::put('ai:cat:'.$results[$i]['hash'], array_diff_key($found, ['source' => 1]), now()->addDays(30));
        }
    }

    private function hash(Business $business, EntryType $type, string $text): string
    {
        return sha1($business->id.'|'.$type->value.'|'.mb_strtolower($text));
    }

    /** True once the same description has been accepted under the same category this many times: time to propose a rule. */
    public static function acceptedTimesNeeded(): int
    {
        return (int) config('ai.rule_proposal_after', 3);
    }
}
