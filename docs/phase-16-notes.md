# Phase 16 — Hardening pass (plan phase 13)

## PostgreSQL
The whole suite (976 tests) passes on SQLite and on PostgreSQL 16 (Docker, `postgres:16-alpine`). Run it with
`DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=54329 DB_DATABASE=<fresh db> DB_USERNAME=postgres DB_PASSWORD=secret IMPORT_TEST_ROWS=300 vendor/bin/pest`.
Findings fixed:
- **Bulk writes were very slow on Postgres.** Updating the same book/account row thousands of times in one transaction (one cached-total update per imported entry) went from 206 s to 59 s for 800 rows once `LedgerAggregates::buffered()` sums the changes per chunk and writes them once. `LedgerAggregates` is now a singleton so every service shares the buffer.
- **Postgres "out of shared memory" on big matches:** `updateOrCreate` per suggested match opens a savepoint each. Matches are now upserted 500 at a time; statement lines are inserted in batches (duplicate lookup per 500, not per line); line status and `cleared_at` updates in `refresh()` are batched; every `whereIn` is chunked (Postgres allows 65 535 parameters).
- **Case-sensitive search:** admin searches (users, clients, payments, audit log, attachments, firms) used `like`, which is case-sensitive on Postgres. They now use `whereLike` (case-insensitive on both).
- **Real bug:** a duplicate-trial insert inside a larger transaction aborted the whole transaction on Postgres (`TrialService` now uses its own savepoint). Three tests were SQLite-specific and now handle Postgres (revision tamper test: the database's append-only trigger refuses the edit; `EXPLAIN` syntax; Pulse toggle).
- One test (`MonitoringModuleTest`, Pulse toggle) only passed on a database without tables at boot; it now re-applies the setting explicitly.

## Measured (Docker Postgres on a Windows laptop, SQLite in memory)
| Check | Result |
|---|---|
| Bulk import, 800 rows, Postgres | 59 s (was 206 s, and super-linear) |
| Reconcile **100 000** lines, SQLite | **16 s** (import 10 s, auto-match 6 s) — was 45 s |
| Reconcile **100 000** lines, Postgres (Docker on Windows) | **69 s** (import 38 s, auto-match 30 s) — was 110 s |

**Target "100 k lines under 30 s": met on SQLite, not met on Postgres in this environment.** On Postgres the time is almost all row writes (statement-line insert 30 s, match insert 14 s, status update 8 s ≈ 0.3 ms per row on Docker Desktop for Windows); PHP work is now small. What was done: auto-match and refresh work on plain rows instead of models; the fuzzy stage looks only at nearby days and amounts, skips the text comparison when it cannot win, and caches date and word parsing; statement lines are inserted with `insertOrIgnore` (no lookup per line). The number needs re-measuring on a Linux Postgres server before it is believed either way. The 1 M-entry list/summary/report timings were **not measured** (harness: `tests/Feature/Perf/HardeningPerfTest.php`; opt in with `PERF=1`, `PERF_ENTRIES`, `PERF_LINES`).

`MatchEngine` no longer scans every entry for every line (amount index, amount-sorted band for fuzzy, day index for combinations) and only searches combinations for the first 2 000 leftovers.

## Security review of phases 9–10 (independent read-only review)
No cross-tenant or IDOR finding. Fixed:
- Auto-posting recurring rules kept running as a creator who had since lost access → now checked per posting (`entries.create` / `transfers.create` + book access); the occurrence fails with a clear message.
- Rule update could loop ~740 k days for `starts_on: 0001-01-01` → `starts_on` must be within 10 years, and the loop is capped.
- Rule templates can no longer set `import_batch_id`, `source`, `entry_at`, `business_id`, `book_id`.
- FX override rate is validated (≤ 10 digits, ≤ 10 decimals).
- Skipping an occurrence is locked; matching locks the statement line.
Left open (low): confirming two suggested matches on one entry at the same moment can both pass the allocation check (needs a lock in `setMatchStatus`); `GET` reconciliation endpoints refresh cached status (write on read) even on a lapsed subscription; no plan quota on statement count; recurring template is not strictly schema-validated.

## OpenAPI
`php artisan docs:openapi` regenerated (279 operations). Not "frozen": the frontend phase will still add fields.
