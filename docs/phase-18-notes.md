# Phase 18: Docker stack and customer site container

Added `docker-compose.yml` + `docker-compose.override.yml`, `docker/` (php Dockerfile with dev/vite/production/web targets, entrypoint, nginx, supervisor, Garage), `.env.docker.example`, `.dockerignore`, `customer-web/` (Next.js). See [DOCKER.md](DOCKER.md).

Verified on Docker Desktop: all 12 services up; migrations ran on PostgreSQL 16; plans seeded; Garage S3 write/read from Laravel; registration through the Next.js proxy; login via `/api/session` and the dashboard rendering the user's name from `/api/v1/me/context`; Vite, Mailpit, Adminer, Redis UI, Garage UI answer.
Not verified: full Pest suite inside the container, the `-f docker-compose.yml` production run (`app` target `production` was built, not started), worker job processing under load, Next.js production image run (dev target was run).
Changes outside Docker: `league/flysystem-aws-s3-v3` ^3.29 added.

## Customer site slice (added after the container)
`customer-web`: business nav, cashbooks list + add, book page with cash in/out/net, entries (paged) and a cash in/out form. Browser mutations go through `/api/call` (bearer from the httpOnly cookie; only `/businesses` and `/me` paths). Checked against the running stack with curl, not clicked in a browser.

## Repo split
Now two repos side by side: `cashbook/cashbook-api` (git@github.com:eugemsystems/cashbook-api.git) and `cashbook/cashbook-front` (git@github.com:eugemsystems/cashbook-front.git). Each has its own Docker stack (compose project `cashbook` and `cashbook-front`); the front reaches the API over the shared `local-net` (alias `cashbook-api`). Git was initialised with the remotes only; nothing committed or pushed. Herd's `cashbook.test` site path moved: re-link it (`herd link` in cashbook-api) if you still use it.

## Customer site: API-backed screens
`cashbook-front` now covers: cashbooks (period filters via `entries/summary?duration=`, search, sort, rename/duplicate/delete, totals), book page (filters, search, cursor paging, add/edit/delete entries), Business Team (members, roles, suspend/remove, invitations), Business Settings (profile PATCH, delete), Subscription & Billing (account, plans, invoices, subscribe/checkout), What's New, Help Docs (+ articles), Contact Us (support tickets + replies), Ask Coach (needs `COACH_DEFAULT_ENABLED=true` and an Anthropic key set by an admin; answers not verified against the real model). Browser calls go through `/api/call` (allow-listed API paths, bearer from httpOnly cookie, idempotency key on POST).
Still missing vs the reference app: imports, recurring, reconciliation, reports/export, contacts/categories/payment-mode management, attachments, custom fields, tags, firms portal, onboarding flow, 2FA/profile screens.

## Bulk entries and report downloads (customer site)

- **Add Bulk Entries** on a book opens an import wizard: upload (CSV, JSON or Excel `.xlsx`; drag and drop), match columns
  (guessed from the headings), check (the queue worker validates every row), review (counts, rows with problems as a CSV)
  and import, with undo. The API now accepts `.json` too: a list of objects, or an object holding one (`{"data": [...]}`);
  the header is the union of the keys. Old `.xls` files must be saved as `.xlsx`. The queue worker must be running.
- **Reports** on a book opens a dialog: report type, PDF / Excel / CSV, duration, page size, columns, a preview and a
  download. The customer app serves files through `GET /api/download` (kinds `report`, `template`, `errors`) so the
  bearer token stays in the httpOnly cookie; uploads go through `POST /api/upload` (multipart).
