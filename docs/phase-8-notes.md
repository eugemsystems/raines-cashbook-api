# Phase 8 — hardening, ops, hand-off

## Security review (findings fixed)
- Money-account balances leaked to members without `totals.view` (list + balance endpoint) → hidden/403.
- Transfers list exposed transfers on books the member cannot see → filtered by visible books.
- Coach quota raced (parallel requests could all pass) and was per-business → account-wide, reserved under a lock, refunded on failure; token metering in `finally`.
- Import undo could run concurrently with a running import → cache lock, 422 `import_running`; `ProcessImport` failure no longer overwrites a finished status.
- XLSX header cells now CSV-injection-safe (`CsvSafe`); unarchiving a book checks the plan's book limit; billing `storeInvoice` requires a public invoice; transfer update/delete lock rows; client note deletion is audited.
Tests: `tests/Feature/Phase8/HardeningTest.php`.

## Dependencies
`composer audit` clean after updates. `npm audit --omit=dev`: 6 vulnerabilities remain (vite 8.3.x, ws, source-map-js, launch-editor chain; dev-server/tooling-side). `npm audit fix` crashed (npm internal error `edgesOut`) — **unresolved**; retry with a clean `node_modules`/`npm ci`. `npm run build` currently fails on a missing generated wayfinder route file (`resources/js/routes/todo-assignment`), unrelated to the backend work; not fixed.

## Added
- Health checks `pending-payments`, `failed-jobs`, `balance-drift`; `imports:purge-stale` (03:30 daily).
- `POST /businesses/{b}/backup` (zip of CSVs).
- `DemoSeeder` (demo@example.test, refuses in production), `LargeBookSeeder`.
- OpenAPI: `php artisan docs:openapi [--check]` → `resources/openapi/saas.yaml`, merged into the served spec per method. Note: the generated file reflects the modules enabled when it was generated; regenerate with the modules you want documented switched on.
- Docs: `RUNBOOKS.md`, `API-CHANGELOG.md`, `FRONTEND-HANDOFF.md`.
Tests: `tests/Feature/Phase8/OperationsTest.php` (backup, purge, health, demo seed, OpenAPI contract, index/EXPLAIN perf in group `slow`).

## DoD (§18) — honest status
Done and tested: tenant isolation, permissions, plan limits, audit, CSV safety, runbooks, OpenAPI coverage of every `api/v1` route, hand-off map.
**Not verified / deferred:**
- Generated TS types (not generated; command in FRONTEND-HANDOFF).
- Sandbox runs of Paystack/Pesepay/ZB/Paynow (no credentials; only faked in tests).
- 100k-row import in a stated time (~250 rows/s measured at 3k rows; 100k not completed).
- Real load test / PostgreSQL run (SQLite only; EXPLAIN test is SQLite).
- Real Anthropic call for Coach (fake model only).
- Coverage >80% not measured.
- npm audit and frontend build, above.
- Business hard-purge (blocked by append-only revisions; policy decision).
