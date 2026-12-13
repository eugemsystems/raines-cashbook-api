# Phase 6: Reports, exports & imports

Plan reference: `docs/SAAS-BACKEND-PLAN.md` §9. Modules: `reports`, `imports` (both in `config/modules.php`).

## Added

### Reports (`/api/v1/businesses/{business}/reports`)
- Five report types: `all_entries` (oldest first, running balance, optional columns), `day_wise`, `contact_wise`, `category_wise`, `payment_mode_wise`.
- Same filter DSL as the entry list (`EntryFilter`). Totals come from `LedgerSummaryService`, transfers excluded, so a report always matches the book header.
- `GET reports/preview` (totals + first 200 rows, needs `reports.view`), `POST reports` (needs `data.export`) writes a PDF (dompdf, remote assets off), XLSX (openspout) or CSV (UTF-8 BOM) to `storage/app/private/reports/{business}/{ulid}.{ext}`; `GET reports` lists the caller's own; the download is a 15-minute signed link at `GET /api/v1/reports/{id}/download` (no `{business}` segment and no token: the signature is the authorisation, so browsers can open it directly).
- PDF and XLSX are plan features (`reports_pdf`, `reports_excel`); CSV is always allowed. Report routes sit outside `subscription.writable`, so an expired account can still get its data out.
- Row cap `reports.max_rows` (20 000) -> `report_too_large`. Files are purged after `reports.retention_days` (7) by `reports:purge-expired` (03:15 daily). Audit event `report.created`.
- CSV/XLSX cells that start with `= + - @` are prefixed with `'` (`App\Support\CsvSafe`); numeric columns are never touched.

### Imports (`/api/v1/businesses/{business}/imports`)
Steps: upload -> mapping -> validate -> commit -> (undo/cancel). Needs `data.import` and the `bulk_import` plan feature; writes are blocked on an expired plan.
- `POST imports` (multipart `file` csv/txt/xlsx, `kind` entries|contacts, `book_id` for entries). The upload is normalised to a UTF-8 CSV on disk (delimiter sniffed, BOM stripped, Windows-1252 converted, blank rows dropped, first sheet of an xlsx). Returns headers, a 5-row sample and a guessed mapping. Limits: 10 MB, 100 000 rows (`reports.import.*`).
- `PUT imports/{id}/mapping`: `date`, `type`, `amount` or `amount_in` + `amount_out`, `remarks`, `contact`, `category`, `payment_mode` (contacts: `name`, `phone`, `type`). Options: `date_format` (Y-m-d, d/m/Y, m/d/Y, d-m-Y, Y/m/d, d.m.Y, auto), `in_values`/`out_values`, `default_type`, `create_missing`, `skip_duplicates` (default true).
- `POST imports/{id}/validate` and `/commit` are queued (`ProcessImport` job; sync in tests). Validation streams the file, writes valid rows to `{ulid}.rows.jsonl` and problems to `{ulid}.errors.csv`, flags rows that match an existing entry (same day, type, amount, remarks) as duplicates. `GET imports/{id}` gives status, counts, `will_create` and the first 50 problems; `GET imports/{id}/errors` downloads the errors CSV (formula-safe).
- Commit: chunks of 500, one transaction per chunk, progress in `committed_through`, so a crashed run resumes without duplicating. Every entry goes through `EntryService::create(..., source 'import')` and carries `import_batch_id`; balances, revisions and audit stay correct. Missing contacts/categories/payment modes are created once, up front, and recorded in `created`.
- `DELETE imports/{id}`: before commit it cancels; after commit it undoes: deletes the batch's entries through `EntryService::delete`, imported contacts, and any created reference rows no remaining entry uses.
- `GET imports/templates/{entries|contacts}`: sample CSV templates.

## Behaviour worth knowing
- A single amount column: a leading `-` or `(...)` means cash out; with a `type` column the words in `in_values`/`out_values` decide.
- Rows with problems are skipped and listed; the rest import. Duplicates inside the file itself are not flagged (two identical sales are legitimate); only matches with existing entries are.
- `auto` date format tries day-first before month-first.
- Imported contacts are skipped when the name already exists (case-insensitive).

## Tests
`tests/Feature/Phase6/ReportsTest.php` (17) and `ImportsTest.php` (21): totals vs `LedgerSummaryService`, all formats, injection, signed-link tampering, purge, plan gating, row caps, tenant and role isolation; import mapping/validation, xlsx, in/out columns, create-missing, duplicates, idempotent commit, resume after crash, undo restoring the ledger exactly, contacts, formula-safe errors file, plan feature and expiry. A scale test (`large file`, group `slow`) defaults to 3 000 rows; set `IMPORT_TEST_ROWS=100000` to run the 100 k case.

## Scale: measured honestly
- 3 000 rows (default scale test): validated, committed and undone in seconds. 10 000 rows: passed, about 4 minutes for upload, validate, commit and undo while two other CPU-heavy runs shared the machine.
- The 100 000-row run was started twice and stopped after roughly 35 minutes without finishing, so **the 100 k Definition-of-Done case is not verified**. Cost is dominated by `EntryService` per row (hash-chained revision, balance update, one nested transaction), roughly 10-25 ms per row on SQLite. For production-size imports expect a queued job running tens of minutes, not seconds.
- Likely next step if that is too slow: a bulk insert path for imports that writes entries and revisions in batches and applies the book/account totals once per chunk (needs care to keep the revision hash chain valid).

## Deferred / not verified
- Reports are generated synchronously up to 20 000 rows; larger exports need a queued path (the `report_requests.status` column is ready for it).
- Saved per-user PDF settings and scheduled/emailed reports.
- Tax-code (VAT) report layouts.
- OpenAPI docs are not updated for the new routes.
- PostgreSQL not exercised (tests run on SQLite); a 1 M-row export and import throughput are unmeasured.
- Imports of transfers and custom-field values are not supported; entry limits per plan (`entries.max_per_book`) are not enforced anywhere yet, imports included.
- A separate frontend for any of this is not built (backend only).
