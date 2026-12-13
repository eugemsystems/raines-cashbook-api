# API changelog

All endpoints are under `/api/v1`. v1 is additive-only from the Phase 8 freeze: new fields and endpoints may appear; none are removed or renamed without `/api/v2`.

## Phase 13
- Added `/businesses/{b}/ai/*`: `suggest-category`, `extract-receipt`, `reconciliations/{r}/lines/{l}/ai-match`, `suggestions/{id}/feedback`, `usage`. Plan feature `ai_assist`, limits `ai.suggestions_per_month`, `ai.extractions_per_month`. Suggestions only; nothing is posted.

## Phase 12
- Added `GET|PUT /businesses/{b}/fx-overrides`, `DELETE …/fx-overrides/{id}` (business's own rate; used for entry conversion before the platform rate), `GET …/insights/fx/unrealised`, `GET …/insights/forecast/consolidated?days=`.
- New alert type `round_numbers`; alerts can now appear right after an entry is saved; owners/admins are emailed about new warning/critical alerts.

## Phase 11
- Added entry rules: `/businesses/{b}/rules` CRUD, `POST rules/{id}/preview|run`, `GET rule-runs`, `POST rule-runs/{id}/undo`. Needs capability `rules.manage` and plan feature `rules` (limit `rules.max`). Rules fill empty category/contact/payment mode/tax/tags on create, import, statement and recurring entries.
- Added `PUT /businesses/{b}/books/{book}/lock {locked_until}`; books expose `locked_until`. Entries dated on or before it return 422 `period_locked` on create/update/move/copy/delete/restore and transfers.
- Bulk entries (`POST …/entries/bulk`) accept `set_tax_code` and `add_tag` (`tag_id`).
- Reconciliation detail: unmatched lines may carry `rule_suggestion`.

## Phase 10
- Added `GET /businesses/{b}/insights/forecast` (per money account: series with low/high band, 30/60/90 checkpoints, runway, scheduled items, assumptions) and `�/forecast/accuracy`. Needs `totals.view` and plan feature `forecast`.
- Added `GET|PATCH /businesses/{b}/insights/alerts`, `POST �/alerts/scan` (types: `duplicate_entry`, `unusual_spend`, `large_cash_out`, `after_hours_bulk`, `fx_rate_outlier`, `negative_balance`, `recurring_overdue`, `recurring_missed`). Needs `reports.view` and plan feature `anomaly_alerts`.
- Added `GET /businesses/{b}/fx-rates` and admin `GET|PUT /admin/fx-rates`, `DELETE /admin/fx-rates/{id}` (permission `insights.fx.manage`). Foreign-currency entries now convert at the published rate (admin override, then provider feed, never older than 7 days) or the entry's own `fx_rate`; with no rate they fail with 422 as before.
- Recurring transfer templates accept `sweep_above` (omit `amount`): each run moves the source account's surplus above that threshold.

## Phase 9
- Added recurring rules: `/businesses/{b}/recurring` CRUD, `pause|resume|run-now`, `occurrences` (+ `approve|skip`), `upcoming?days=`. Needs plan feature `recurring`, limit `recurring.max`.
- Added reconciliation: `/statements` (JSON lines or CSV), `/reconciliations` with `auto-match`, `matches` (+ `confirm|reject`), `lines/{l}/ignore`, `create-entry-from-line`, `variance`, `complete`, `reopen`. Needs capability `reconcile` and plan feature `reconciliation`.
- Entries gain statuses: a reconciled entry returns 422 `entry_reconciled` on update/delete/move until its reconciliation is reopened.
- Business roles: `admin` and `primary_admin` now hold `reconcile` and `rules.manage`.

## Phase 8 (freeze)
- Added `POST /businesses/{b}/backup` (zip of CSVs; needs `data.export`, throttled 5/hour).
- Money-account list hides `balance` for members without `totals.view`; the balance endpoint returns 403 for them.
- Transfers list only shows transfers touching books the member can see.
- Invoices can only be fetched when public/owned (`is_public` required on `storeInvoice`).
- Coach: monthly quota counts per account and is reserved before the model call; a failed question is refunded.
- Import undo returns 422 `import_running` while an import is processing.
- OpenAPI: all `api/v1` routes are documented (generated file merged into the served spec).

## Phases 2–7
See `docs/phase-N-notes.md`: businesses/tenancy (2), cashbooks & entries (3), billing & gateways (4), admin console (5), reports & imports (6), content/support/Coach (7).

## Phases 14–16
- New: `/businesses/{b}/inbox*`, `/businesses/{b}/bank-connections*`, public `/webhooks/inbound-email` and `/webhooks/whatsapp` (signed), `/firms*`, `/businesses/{b}/firm-links*`, `/brand?host=`, `/admin/firms*` (permissions `firms.firms.view|manage`).
- Entry `source` can now be `inbox`; rules accept the trigger `inbox`.
- Reconciliation: statement import and auto-match are batched; `starts_on` of recurring rules must be within 10 years; FX override `rate` is at most 10 digits and 10 decimals; auto-posting recurring rules fail with `recurring_no_access` when their creator lost access.
- Admin search fields are case-insensitive on Postgres.
