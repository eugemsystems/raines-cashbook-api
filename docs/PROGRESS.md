# Progress tracker

Updated at the end of every piece of work. Source plan: [SAAS-BACKEND-PLAN.md](SAAS-BACKEND-PLAN.md). Per-phase detail: `phase-N-notes.md`.
**Numbering note:** phases 0–8 follow plan §16; phases 9 onward are the consolidated-plan items (recurring + reconciliation, insights, rules, AI assist, inbound channels, firms, hardening), chosen with the owner.

Last full test run: **990 tests on SQLite (985 passed, 5 skipped)** and the same suite on **PostgreSQL 16** (see [phase-16](phase-16-notes.md)) · Pint clean · Larastan: only the old `SessionService.php:47` error.

## Completed

| # | Phase | Notes |
|---|---|---|
| 0 | Foundations (Money/AmountParser, tenancy base, idempotency, 402 handling, rate limiters, hash chain, FX skeleton) | [phase-0](phase-0-notes.md) |
| 1 | Tenancy (businesses, members, invitations, roles incl. accountant) | [phase-1](phase-1-notes.md) |
| 2 | Core bookkeeping (books, money accounts, transfers, contacts, categories, tax codes, entries, hash-chained revisions, attachments, filters) | [phase-2](phase-2-notes.md) |
| 3 | Billing core (plans, trial, entitlements, subscriptions, invoices, coupons, reminders, read-only lock) | [phase-3](phase-3-notes.md) |
| 4 | Payment gateways (Paystack, Pesepay, ZB, Paynow, polling, webhooks) | [phase-4](phase-4-notes.md) |
| 5 | Admin console APIs (clients, payments, plans/coupons, analytics, announcements) | [phase-5](phase-5-notes.md) |
| 6 | Reports/exports and bulk imports (CSV, PDF, XLSX, undo) | [phase-6](phase-6-notes.md) |
| 7 | Coach (beta), help centre, changelog, support tickets | [phase-7](phase-7-notes.md) |
| 8 | Hardening: security review fixes, dependency audit (composer), health checks, backup export, demo/large seeders, OpenAPI generator, runbooks, hand-off doc | [phase-8](phase-8-notes.md) |
| 9 | Recurring entries/transfers and bank reconciliation (statements, matcher, lock/reopen) | [phase-9](phase-9-notes.md) |
| 10 | Insights: cash-flow forecast, anomaly alerts, FX rates (provider feed + admin overrides), sweep transfers | [phase-10](phase-10-notes.md) |
| 11 | Rules engine, bulk-edit extensions, book period lock, matcher rule suggestions | [phase-11](phase-11-notes.md) |
| 12 | Insights extras: round-number detector, entry-time alerts, alert emails, per-business FX override, unrealised FX report, consolidated forecast | [phase-12](phase-12-notes.md) |
| 13 | AI assist: category suggestions (rules → history → model), receipt extraction, match assist, feedback, usage/quotas | [phase-13](phase-13-notes.md) |
| 14 | Inbound channels: email and WhatsApp intake, upload, AI reading, review/accept inbox, bank-feed sync framework | [phase-14](phase-14-notes.md) |
| 15 | Firms: white-label portals, client links with firm access, firm-paid billing, custom domains, admin | [phase-15](phase-15-notes.md) |
| 16 | Hardening: PostgreSQL run and fixes, bulk-write and reconcile performance, phase 9–10 security review | [phase-16](phase-16-notes.md) |
| 17 | Admin pages: clients, payments, plans, analytics, announcements, exchange rates, firms (typecheck, build and route tests pass; not yet clicked through in a browser) | [phase-17](phase-17-notes.md) |
| 18 | Docker stack (web, app, worker, vite, PostgreSQL, Redis, Garage, Mailpit, Adminer, Redis UI) and a Next.js customer-site container | [phase-18](phase-18-notes.md), [DOCKER](DOCKER.md) |

Docs delivered: `RUNBOOKS.md`, `API-CHANGELOG.md`, `FRONTEND-HANDOFF.md` (screen-to-endpoint map + generated index), OpenAPI (`openapi/saas.yaml`, `php artisan docs:openapi`, 279 operations).

## Phase 8 leftovers

| Item | Status |
|---|---|
| `npm audit` | **Done for production deps: 0 vulnerabilities** (`npm audit --omit=dev`). Updated vite 8.4.1, concurrently, plus `overrides` for `ws` and `@babel/core`. 7 dev-tooling-only findings remain (vitest/tinypool inside `vite-plus@0.3.0`); the fix is `vite-plus@1.9.0`, which npm refuses because of a peer-dependency conflict, so it waits for upstream. |
| Frontend build | **Done.** `npm run build` and `tsc --noEmit` pass. Cause was Wayfinder not generating routes for the disabled notes/todos modules; `vite.config.ts` now generates them with those modules on (runtime module state is unchanged). |
| Generated TypeScript API types | **Done.** `npm run types:api` writes `resources/js/types/api.d.ts` from the merged OpenAPI spec (`php artisan docs:openapi --merged=...`). |
| Real 100k-row import timing | **Not completed.** The Postgres import slowdown was fixed (800 rows: 206 s → 59 s); a 100 k-row import was not re-run. |

## Remaining

**Needs an owner decision or outside input**
- Anthropic API key (Coach and AI assist have only run against a fake model).
- Sandbox/live credentials for Paystack, Pesepay, ZB, Paynow (gateway flows only faked in tests).
- FX provider choice and ZiG rate policy (generic HTTP provider is in place, untested live).
- A real bank-feed provider, WhatsApp Business and inbound-email provider accounts (all tested with fakes).
- Terms of Service, Privacy Policy, invoice/tax wording, product name/domain/logo; tax presets per launch country.
- Business hard-purge vs. append-only revisions / audit-retention policy.

**Backend work still open**
- **Reconcile speed:** 100 000 statement lines take 16 s on SQLite (target 30 s met) but 69 s on Postgres in Docker on Windows, where row writes dominate; re-measure on a Linux server. 1 M-entry list/summary/report timings are not measured (harness: `tests/Feature/Perf`). See [phase-16](phase-16-notes.md).
- `GET /me/context` does not yet list firm-granted businesses separately; firm-paid clients are not itemised on the firm's invoice; custom-domain TLS is an ops task.
- Low-severity items from the phase 9–10 security review (see phase-16 notes).
- Plan rows already in a database are not changed by the seeder: the new plan features/limits (`inbox`, `bank_feeds`, `firms`, `white_label`, `custom_domain`, `inbox.items_per_month`, `firm.*`) need an admin edit or a data migration on existing installs.

**Not verified yet**
- Real load test and coverage > 80 % (no coverage driver installed).
- Reconciliation and forecast accuracy on real data.

**Frontend**: admin pages for the SaaS APIs are done (phase 17) except help-centre, support-ticket and coach-settings pages. The customer app is now a Next.js container (`../cashbook-front`, sign-in and dashboard only); businesses, books, entries, reports, reconciliation, inbox and firms portal are not built — see `FRONTEND-HANDOFF.md`.
