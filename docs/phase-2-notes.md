# Phase 2 — Core bookkeeping (module `cashbooks`): notes

Implements Phase 2 of [SAAS-BACKEND-PLAN.md](SAAS-BACKEND-PLAN.md) as re-scoped by §22: books, **money accounts**, contacts, categories (light chart of accounts), payment modes, **tax codes**, **tags**, custom fields, entries, **hash-chained revisions**, transfers, aggregates, filter DSL, summary, bulk actions, undo, reconcile command. APIs §6.4–6.5 and §21.1/21.3.

## What was added

| Area | Files |
|---|---|
| Tables | `2026_12_06_100000_create_cashbook_tables`: `books`, `money_accounts`, `contacts`, `tax_codes`, `categories`, `payment_modes`, `tags`, `custom_fields`, `transfers`, `entries`, `entry_tag`, `entry_revisions` |
| Models | `Book`, `MoneyAccount`, `Contact`, `TaxCode`, `Category`, `PaymentMode`, `Tag`, `CustomField`, `Transfer`, `Entry`, `EntryRevision`, `BookMember`; enum `EntryType`. All tenant tables use `BelongsToBusiness` + `HasPublicUlid` |
| Services (`app/Services/Cashbooks`) | `EntryService` (the only writer of the ledger), `EntryInputResolver`, `EntryFilter` + `EntryQuery` (the §7.3 DSL), `LedgerSummaryService`, `LedgerAggregates`, `EntryRevisionWriter`, `LedgerAuditVerifier`, `TaxCalculator`, `BookService`, `MoneyAccountService`, `TransferService`, `EntryBulkService`, `BusinessDefaults` |
| Access | `BusinessAccess` extended: `can(..., $book)`, `canAccessBook`, `visibleBookIds`, `canModifyEntry` |
| API | `routes/cashbooks.php`, controllers in `app/Http/Controllers/Api/V1/Cashbooks/`, requests, resources |
| Command | `php artisan cashbooks:reconcile-balances [--business=] [--fix]` (scheduled daily 02:30) |
| Config | `business_permissions.php`: `accounts.manage`, `transfers.create`, `employee_edit_window_hours` (24), `entry_undo_window_minutes` (60) |
| Provisioning | `BusinessProvisioner::create` now also seeds a default "Cash" account, a first "Business Book", and the categories / payment modes from the templates (`BusinessDefaults`, idempotent) |

## Behaviour worth knowing

* **Entries are born with every column later phases need** (`account_id`, `fx_rate`, `base_amount_minor`, tax columns, `transfer_id`, `is_transfer`, reserved `cleared_at` / `reconciliation_id` / `recurring_rule_id` / `inbox_item_id` / `import_batch_id` without FKs) so nothing is retrofitted.
* **Money:** `amount` is an expression (`"100+200*3"`) parsed server-side by `AmountParser`; stored as positive integer minor units in the *account's* currency, plus a snapshot of the amount in the business base currency and the rate used. A foreign-currency account needs `fx_rate` on the entry until the FX rate sources exist (Phase 10); without one the API answers 422 `fx_rate`.
* **Tax:** `tax_code_id` + `amount_includes_tax`; net/tax/gross are integers, tax rounded half-up, net + tax = gross always. No rates are hard-coded; a business creates its own tax codes.
* **Aggregates** (`books.cached_*`, `money_accounts.cached_balance_minor`) change in the same transaction as the entry; transfers are excluded from income/expense. The nightly command recomputes from the ledger, reports drift and with `--fix` corrects it.
* **Revisions:** every create / update / delete / restore / move appends a row to `entry_revisions`, hash-chained per business (the business row is locked while appending). `GET …/audit/verify` recomputes the chain and names the first broken revision. On PostgreSQL a trigger rejects UPDATE/DELETE of that table.
* **Concurrency:** `PATCH` needs the `version` the client last saw; stale → 409. Changing money fields (`amount`, `account_id`, `tax_code_id`, `amount_includes_tax`, `fx_rate`) requires sending `amount` again.
* **Transfers:** two legs (+ optional fee expense) written atomically, flagged `is_transfer`. Legs cannot be edited or deleted on their own (422 `transfer_entry`); `PUT/DELETE /transfers/{id}` rewrites/removes all legs.
* **Roles:** admins/primary admin do everything; accountants work the ledger, accounts' transfers, contacts and reference data but cannot create books; employees see only assigned books (404 otherwise), add entries unless their book role is `viewer`, edit/delete **own** entries within 24 h, and see totals only where the book toggle `can_view_totals` is on (book list then shows `totals: null`).
* **Tenant isolation:** every lookup goes through `forBusiness()`; ulids from another tenant are "not found" (404) or a validation error — never reach data. Filters resolve ulids per business.
* **Deleting reference data:** categories / payment modes in use need `?reassign_to=` (or archive); tax codes in use can only be deactivated; custom fields are archived, never hard-deleted.

## Deviations from the template conventions

* The cashbooks controllers are **resource-style** (several small actions per class) and most reference-data endpoints validate **inline** (`$request->validate`) instead of one FormRequest per action — to keep ~60 routes manageable. Entry endpoints use FormRequests. Convert later if the single-action rule must be strict.

## Deferred / not built

* **Entry attachments** (max 4, images/PDF, quota) — not wired to the Media module yet.
* **`balance_after` running balance** on the entry list (needs a window query wrapped around the cursor pagination).
* **Entitlements** (`books.max`, `accounts.max_per_business`, `custom_fields.enabled`, entries/month) and the `subscription.writable` 402 lock — Phase 3. Placeholder cap of 20 custom fields.
* **Queued bulk/duplicate** above the sync caps (bulk: 200 entries; duplicate-with-entries: 5 000).
* **Contact import**, category/chart CSV import-export, `PUT categories/order` reorder (payment modes have it), search endpoint — later phases.
* **FX rates table / admin override / live refresh** — Phase 10; only manual rate per entry/transfer now.
* **OpenAPI** (`resources/openapi/openapi.yaml`) not updated for Phases 1–2 endpoints, the `Idempotency-Key` header or the 402 shape.
* The `entry_revisions` trigger blocks the cascade of a hard business purge; the purge job (Phase 8) must drop/disable it deliberately.

## Tests and results

* `tests/Feature/Phase2/CashbooksTest.php`: 41 tests, all pass — provisioning defaults, amount expressions and bad input, tax rounding table, FX snapshot, aggregates and revisions, optimistic lock, undo window, hash-chain verification and tamper detection, transfers (both legs, totals unaffected, leg protection), cross-tenant isolation (routes, ids, filters), employee/accountant/viewer/admin rules, filter DSL + cursor pagination + LIKE escaping, inline contacts, category rules, custom fields, bulk with partial failure, duplicate book, drift command, idempotency replay, module-off, route-table `business.member` guard.
* Full suite: **734 tests, 704 passed, 29 failed** — the same 29 environmental failures as before (unbuilt Vite assets, 2 × API docs 404). No regressions.
* Pint clean. Larastan clean except the pre-existing `SessionService.php:47`. The temporary `trait.unused` ignore in `phpstan.neon` was removed (models now use the trait).
* **Not verified:** PostgreSQL (the migration's CHECK constraint, `pg_trgm` index and append-only trigger are pgsql-only and have never run); the **1 M-entry performance budget** (needs PostgreSQL and a load fixture — Phase 8); the frontend; `composer ci:check` end to end.

## Definition of Done (plan §16 Phase 2)

- [x] Full CRUD with the permissions matrix (§5.2)
- [x] Leakage suite and amount-expression tests
- [ ] 1 M-entry perf budget — **not measured**
- [ ] Attachments, `balance_after`, entitlements, OpenAPI — deferred as listed
