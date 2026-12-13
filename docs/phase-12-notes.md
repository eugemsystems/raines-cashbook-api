# Phase 12 — Insights extras

Finishes the items phase 10 deferred (plan §21.7, §21.1). Same `insights` module and plan features.

## Alerts
- **Round-number detector** (`round_numbers`, info): three or more cash-outs that are exact multiples of 1 000.00 (`insights.anomalies.round_*`) on one account within a month.
- **Alerts at entry time**: `EntryService::create` runs the cheap detectors (duplicate, unusual spend, large cash-out, round number, FX outlier) for hand-typed entries (source `manual`/`api`) when the `insights` module is on and the plan has `anomaly_alerts`. Imports, statements and recurring posts are left to the nightly scan. Failures are reported, never block saving.
- **Notifications**: when new warning/critical alerts are raised (nightly or at entry time) the primary admin and admins get one email (`BusinessNoticeNotification`); `config('insights.notify')` switches it off. Info alerts do not email.

## FX
- **Per-business rate override**: `business_fx_overrides`; `GET /fx-overrides`, `PUT /fx-overrides {base, quote, rate}`, `DELETE /fx-overrides/{id}` (`books.manage` to change, `totals.view` to read, audited). Entry conversion order: the entry's own `fx_rate`, then the business override (direct or inverse), then the platform rate.
- **Unrealised FX gain/loss**: `GET /insights/fx/unrealised` — per foreign-currency account, what its net entry movement is worth at today's rate (override first) minus the base amounts booked when the entries were made. Opening balances are excluded (no booked rate). Accounts with no available rate are listed under `skipped_accounts`.
- **Consolidated forecast**: `GET /insights/forecast/consolidated?days=` sums every active account's forecast converted to the base currency at today's rate (plan feature `forecast`).

## Tests
`tests/Feature/Phase12/InsightsExtrasTest.php` (7). Larastan clean (only the old `SessionService.php:47`).

## Not done / deferred
- "Dismissals teach per-business thresholds"; a "preferred rate source" switch beyond the override; realised FX gain/loss on settlement; notification preferences per user (all admins get the email).
- Consolidated forecast converts at one rate (today's); it does not model future rate moves.
