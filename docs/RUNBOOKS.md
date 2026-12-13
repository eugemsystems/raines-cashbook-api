# Runbooks

Health: `/health` (spatie/health) includes `pending-payments`, `failed-jobs`, `balance-drift`. Scheduler must run (`php artisan schedule:run` each minute) and a queue worker must be up.

## Webhook outage (gateway events not arriving)
1. Check the gateway dashboard for failed deliveries; confirm our endpoint returns 200 (`/api/v1/billing/webhooks/paystack` and `/api/v1/billing/webhooks/{gateway}/{invoice}`) and the secret in Admin â†’ Gateways matches.
2. Payments still reconcile: `billing:poll-pending` polls gateways for payments stuck `pending`. Run it manually: `php artisan billing:poll-pending`.
3. After recovery, replay missed events from the gateway dashboard; handlers are idempotent (unique event id).

## Stuck payments
`pending-payments` health check warns when payments stay pending > threshold. Run `php artisan billing:poll-pending`; if the gateway says paid but we say pending, confirm via `POST /admin/payments/{invoice}/verify`. Never mark paid by hand without the gateway reference; use the audited admin action.

## Balance drift
`cashbooks:reconcile-balances` recomputes cached book/account totals from entries. Report only: `php artisan cashbooks:reconcile-balances`; repair: add `--fix`; one tenant: `--business=<ulid>`. Drift in a full run raises the `balance-drift` check. Investigate the cause (entries are only written by `EntryService`; look for raw SQL or restored backups) before ignoring recurrences.

## Failed or stuck imports
Status stays `importing` > 30 min: check the queue worker; re-dispatch is safe (`committed_through` resumes). `imports:purge-stale --days=7` (nightly) removes abandoned uploads and staged files. A user can undo a finished import (blocked with `import_running` while it runs).

## Coach outage / cost
Settings â†’ Coach: change the model or API key; turn Coach off per business (`coach_enabled`) or globally via `COACH_DEFAULT_ENABLED=false` / disabling the `coach` module in Admin â†’ Modules; failed calls are not charged. Usage per account/month is in Admin â†’ Coach usage.

## Queue backlog
`php artisan queue:monitor`; restart workers after deploy (`queue:restart`); failed jobs: `queue:failed`, `queue:retry all`.

## Backup / restore drill
- Database: take a nightly dump (`pg_dump` / copy the SQLite file) and `spatie/laravel-backup` if enabled; store off-box.
- Restore drill (quarterly): restore the dump to a scratch DB, run `php artisan migrate --force`, then `cashbooks:reconcile-balances` â€” expect no drift â€” and open a business in the app.
- Per-customer export: `POST /businesses/{b}/backup` gives that business's CSV zip (not a restore format; it is for portability/support).
- Business hard-purge is deliberately not implemented: `entry_revisions` is append-only (DB trigger) and audit retention is a policy decision. Soft-deleted businesses stay until that is decided.

## Recurring rules not posting
`recurring:run` runs every 5 minutes (scheduler must be up). Check `GET /businesses/{b}/recurring/{rule}/occurrences`: `failed` rows carry the reason (archived book, plan limit, deleted category or creator). Fix the cause; the rule moves on to its next date, so post the missed one with `POST …/run-now` or add the entry by hand. Occurrences are unique per rule and date, so re-running the command never double-posts.

## Reconciliation stuck or wrong
- Variance not zero: `GET …/reconciliations/{r}/variance` shows closing, opening, cleared and the difference. Typical causes: an entry on the wrong account, a statement line imported twice (fingerprints stop exact repeats only), or opening balance of the money account not matching the statement.
- A reconciled entry must change: reopen the latest reconciliation of that account (`POST …/reopen`), edit, reconcile again. Older ones must be reopened newest-first. Both actions are in the audit log.
- Reopen/complete update `entries.cleared_at` / `reconciliation_id` directly (no entry revision rows); the audit log is the record.

## Exchange rates stale or missing
Health check `fx-rates` warns when the newest provider rate is older than `fx.stale_after_days` (3) and fails when the last `fx:refresh` errored. Check `FX_PROVIDER_URL` / key, run `php artisan fx:refresh`, and read the error. Meanwhile publish a rate with `PUT /admin/fx-rates` (admin overrides never expire and beat the feed). Entries that already exist keep the rate they were saved with; only new entries are blocked (422) when no rate is available, and users can type their own rate.

## Alerts too noisy / forecast looks wrong
Dismissed alerts never come back (each finding has a fingerprint). Thresholds live in `config/insights.php`. The forecast only trusts history after 28 days and 10 entries, and leaves out transfers and recurring-generated entries (those are scheduled separately); `assumptions` in the response says what was used. `GET …/forecast/accuracy` shows how past projections compared with reality. Nightly job: `php artisan insights:run [--business=] [--anomalies|--forecast]`.

## Inbound channels and firms (phases 14â€“15)
Env: `INBOX_EMAIL_DOMAIN` (domain of the per-business receiving address), `INBOX_EMAIL_SECRET` (HMAC key the email provider signs deliveries with, header `X-Inbound-Signature`), `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_TOKEN`, `FIRMS_BASE_DOMAIN` (firm portals live at `<slug>.<domain>`). Webhooks are `/api/v1/webhooks/inbound-email` and `/api/v1/webhooks/whatsapp`; they stay reachable in maintenance mode.
Scheduler: `bank-feeds:sync` and `firms:verify-domains` run hourly (the server cron must run `schedule:run` every minute). Custom domains need a TXT record the firm copies from its settings, and a TLS certificate issued by whoever runs the web server.
Postgres: run the suite against it with `DB_CONNECTION=pgsql` and a fresh database; use `IMPORT_TEST_ROWS=300` to keep the large-import test short.
