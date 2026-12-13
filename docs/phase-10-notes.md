# Phase 10 — Insights (forecast, anomaly alerts, FX rates, scheduled sweeps)

Covers plan §21.7 (forecast, anomaly alerts) and §21.1 (live FX, automated transfers). Module `insights`; plan features `forecast`, `anomaly_alerts` (seeded for trial/business/pro; existing plan rows are not changed by the seeder).

## Exchange rates
- `fx_rates` table (platform-wide): `provider` rows from `fx:refresh` (daily 04:00), `admin` overrides that win. `DbFxRateSource` is now registered in `FxService`: direct pair → inverse → cross through `FX_BASE` (USD). Provider rows older than 7 days are not used; admin rows never expire. A foreign-currency entry with no rate still fails (422) unless the entry carries its own `fx_rate`.
- `FxRateProvider` interface + `HttpFxRateProvider` (generic JSON: `FX_PROVIDER_URL` with `{base}`, reads `rates`/`conversion_rates`). **Which commercial provider (and ZiG interbank vs parallel policy) is still an open decision**; nothing is hard-coded, and with no URL configured `fx:refresh` does nothing.
- Health check `fx-rates`; `GET /businesses/{b}/fx-rates` (rate + source + date for a pair); admin `GET|PUT /admin/fx-rates`, `DELETE /admin/fx-rates/{id}` (audited).

## Forecast (`ForecastService`)
Per money account: today's balance + scheduled recurring items (entries and transfers with a fixed amount) + day-of-week average of unscheduled history (transfers and recurring-generated entries excluded; needs ≥ 28 days and ≥ 10 entries, otherwise the projection is flat and `assumptions.history = insufficient`). Band = 80 % interval on the unscheduled part only. Output: daily series, 30/60/90 checkpoints, lowest point, `negative_on`, `at_risk_on` (low band < 0), `runway_days`, scheduled list. Deterministic (tested). `forecast_snapshots` are stored nightly and settled against the real balance; `GET …/forecast/accuracy` gives mean error % and within-band %.

## Anomaly alerts (`AnomalyService`, `insights:run` nightly 02:45, plus `POST …/alerts/scan`)
Detectors: duplicate entries, unusual spend vs category history (z-score), large cash-out vs balance, employee after-hours/weekend bulk entry, FX rate outlier, negative balance (auto-resolves on recovery), overdue recurring rule, failed/unapproved recurring occurrence. Each finding has a fingerprint (unique per business), so nothing alerts twice and dismissed stays dismissed.

## Scheduled transfers
Recurring transfer templates accept `sweep_above` (no `amount`): each run moves the source account's surplus above the threshold, or records a `skipped` occurrence when there is none. The forecast lists such rules under `assumptions.skipped_rules` (the amount depends on the balance that day).

## Tests
`tests/Feature/Phase10/InsightsTest.php` (17): refresh/stale/failed-refresh/health, direct-inverse-cross resolution and override priority, foreign-currency entry conversion, rate and admin APIs, forecast (history guard, determinism, scheduled items, negative warning, sweep handling, snapshots/accuracy, API/permissions/plan gate), anomaly detectors and idempotency/dismissal, after-hours bulk, negative balance + overdue recurring, nightly command and plan gating, tenant isolation.
Seeder/permission count tests updated (58 permissions). Pint clean; Larastan only the old `SessionService.php:47`.

## Not done / deferred
- Round-number / just-below-limit detector; cheap checks on entry create (alerts are nightly or on demand); notifications per preference; "dismissals teach per-business thresholds" (dismissal only suppresses that finding).
- Per-business manual FX override and "preferred rate source" setting (entries accept a manual `fx_rate` already); unrealised FX gain/loss report; consolidated multi-currency forecast (forecast is per account, in its own currency).
- Real FX provider integration is untested against a live service (HTTP faked in tests).
- Statistical model is deliberately simple (no seasonality beyond day-of-week, no trend); accuracy on real data is unmeasured.
- Forecast ignores unpaid invoices/receivables (no invoicing module).
