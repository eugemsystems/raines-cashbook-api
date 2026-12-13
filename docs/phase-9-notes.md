# Phase 9 — Recurring transactions + reconciliation

"Phase 9" here = consolidated-plan items §21.4 (recurring) and §21.5 (reconciliation, deterministic core). The plan's own Phase 9 (AI assist) and later phases are not started.

## Recurring (module `recurring`)
- Tables `recurring_rules`, `recurring_occurrences` (unique `(rule_id, occurrence_date)`).
- `RecurrenceCalculator` (pure): daily/weekly/monthly/yearly, interval, `by_weekday`, `by_monthday`; day 31 and 29 Feb clamp to the month's last day.
- `RecurringService`: create/update/pause/resume, `runDue` (command `recurring:run`, every 5 min), `runNow`, approve/skip pending occurrences, `upcoming`. Catch-up policy `skip | post_all | post_latest`; `auto_post=false` leaves `pending` occurrences for approval; a failed post is stored on the occurrence (`failed` + reason) and does not block later dates; `max_occurrences` / `ends_on` end the rule.
- Entries are created through `EntryService` with `source='recurring'` and `recurring_rule_id`; transfers through `TransferService`.
- Plan gate: feature `recurring`, limit `recurring.max` (seeded for trial/business/pro; **existing plan rows are not changed by the seeder**, edit them in the admin plans editor).
- Writing needs `entries.create` (or `transfers.create`) plus `entries.update.any`, i.e. owner, admin or accountant; employees cannot manage rules.

## Reconciliation (module `reconciliation`)
- Tables `bank_statements`, `statement_lines` (unique `(money_account_id, fingerprint)`), `reconciliations`, `reconciliation_matches` (N:M with allocated amounts: 1 line ↔ N entries, N lines ↔ 1 entry).
- Statement import: JSON `lines` or a CSV (`StatementCsvReader`: guessed or mapped columns, single amount or debit/credit, `d/m/Y` etc.). Re-importing the same lines is skipped (counted as `duplicates`); genuinely repeated identical lines inside one file are numbered.
- `MatchEngine` (pure, deterministic): exact (amount + date window, reference token → 0.99, unique 0.90, closest date 0.80) → fuzzy (amount tolerance, wording, date; 0.60–0.89) → bounded subset-sum for batch deposits / part payments (capped candidates and operations). Everything is stored as `suggested`; `auto_confirm` confirms only exact matches ≥ 0.95. No AI stage yet.
- Lifecycle: start → auto-match / manual matches / ignore line / create entry from line → variance (`closing − (account opening + Σ cleared entries)`) → complete (zero variance and no unresolved lines, or an adjustment entry) → reopen (latest completed one per account only).
- Entries: matched = `cleared_at`; completed = `reconciliation_id`. `EntryService` refuses update/delete/move/leg removal of reconciled entries (`entry_reconciled`).
- Capability `reconcile` (owner, admin, accountant); plan feature `reconciliation`.

## Tests
`tests/Feature/Phase9/{RecurringTest,ReconciliationTest}.php` (20): month-end maths, idempotency, catch-up policies, approval flow, failure isolation, transfers, scheduler command, API and permissions, plan gate, tenant isolation; statement import and CSV, full match/complete/lock/reopen flow, adjustment, batch deposit and part payments, impossible matches, matcher precision (≥ 95 % on a 60-pair labelled fixture) and bounded search time.
Suite: 914 tests, 911 passed, 3 skipped; Pint clean; Larastan only the old `SessionService.php:47`.

## Not done / deliberately deferred
- AI match assist and receipt/categorisation AI (plan §21.6), rule-based stage 2 of the matcher (needs the rules engine from §21.3; currently only exact/fuzzy/combo).
- `books.locked_until` period lock (§21.5) — setting does not exist yet.
- Bank feeds (`source=feed`), statement PDF/OFX import.
- Reconcile/complete write `cleared_at` / `reconciliation_id` directly without `entry_revisions` rows (audit log only); decide whether the hash chain must cover them.
- Locking is per entry; no cross-statement overlap detection beyond line fingerprints.
- Performance target (100k statement lines < 30 s) not measured; statements are capped at 5,000 lines per upload (`config/reconciliation.php`).
- Entries recurring on a user-chosen timezone use the business timezone at noon; DST edge cases untested.
