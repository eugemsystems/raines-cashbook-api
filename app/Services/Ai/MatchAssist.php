<?php

namespace App\Services\Ai;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\MoneyAccount;
use App\Models\Reconciliation;
use App\Models\StatementLine;
use App\Models\User;
use App\Support\Money\Currency;
use App\Support\Money\Money;

/**
 * For a statement line the matcher could not place: asks the model to rank a short list of candidate entries. The model sees
 * only the line text, amount and date plus anonymous candidate tokens; its answer is a ranking, never a confirmed match.
 */
class MatchAssist
{
    public function __construct(private readonly AiGateway $ai) {}

    /** @return array<string, mixed> */
    public function rank(Business $business, ?User $user, Reconciliation $rec, StatementLine $line): array
    {
        $account = MoneyAccount::query()->forBusiness($business)->findOrFail($rec->money_account_id);
        $currency = Currency::of($account->currency);
        $type = $line->amount_minor >= 0 ? EntryType::CashIn : EntryType::CashOut;
        $window = (int) config('ai.match_window_days', 15);

        $candidates = Entry::query()->forBusiness($business)->where('account_id', $account->id)->whereNull('reconciliation_id')->where('type', $type->value)
            ->whereBetween('entry_at', [$line->posted_on->copy()->subDays($window)->startOfDay(), $line->posted_on->copy()->addDays($window)->endOfDay()])
            ->get()->sortBy(fn (Entry $e): int => (int) abs($e->entry_at->diffInDays($line->posted_on)))->take((int) config('ai.match_candidates', 15))->values();

        if ($candidates->isEmpty()) {
            return ['suggestion_id' => null, 'ranking' => [], 'note' => 'No unreconciled entries near that date.'];
        }

        $tokens = [];
        $payload = [];

        foreach ($candidates as $n => $e) {
            $token = 'e'.($n + 1);
            $tokens[$token] = $e;
            $payload[] = ['id' => $token, 'amount' => (new Money($e->amount_minor, $currency))->toDecimalString(), 'date' => $e->entry_at->toDateString(), 'text' => mb_substr((string) $e->remarks, 0, 80)];
        }

        try {
            $answer = $this->ai->structured(
                $business, $user, 'match',
                'You help reconcile a bank statement. Rank which candidate entries (if any) are the same transaction as the bank line, best first. Only include candidates that plausibly match, with a confidence between 0 and 1 and a short reason.',
                [['type' => 'text', 'text' => json_encode(['bank_line' => ['text' => mb_substr($line->description, 0, 200), 'amount' => (new Money(abs($line->amount_minor), $currency))->toDecimalString(), 'direction' => $type === EntryType::CashIn ? 'in' : 'out', 'date' => $line->posted_on->toDateString()], 'candidates' => $payload], JSON_UNESCAPED_UNICODE)]],
                ['type' => 'object', 'properties' => ['ranking' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string'], 'confidence' => ['type' => 'number'], 'reason' => ['type' => 'string']], 'required' => ['id', 'confidence']]]], 'required' => ['ranking']],
            );
        } catch (AiUnavailable) {
            throw new BusinessRuleException('ai_unavailable', 'The match assistant is not available right now.');
        }

        $ranking = [];

        foreach ((array) ($answer['ranking'] ?? []) as $r) {
            $entry = $tokens[(string) ($r['id'] ?? '')] ?? null;

            if ($entry !== null && ! isset($ranking[$entry->ulid])) {
                $ranking[$entry->ulid] = ['entry_id' => $entry->ulid, 'confidence' => round(max(0.0, min(1.0, (float) ($r['confidence'] ?? 0))), 3), 'reason' => mb_substr((string) ($r['reason'] ?? ''), 0, 200)];
            }
        }

        $ranking = array_values($ranking);
        $row = EntrySuggestion::create([
            'business_id' => $business->id, 'kind' => 'match', 'statement_line_id' => $line->id, 'input_hash' => sha1($line->id.'|'.$rec->id), 'input' => mb_substr($line->description, 0, 200),
            'suggestion' => ['ranking' => $ranking], 'confidence' => $ranking[0]['confidence'] ?? 0, 'source' => 'ai', 'status' => 'pending',
        ]);

        return ['suggestion_id' => $row->ulid, 'ranking' => $ranking, 'auto_confirm' => false];
    }
}
