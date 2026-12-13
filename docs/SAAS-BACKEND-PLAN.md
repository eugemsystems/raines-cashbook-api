# SaaS Bookkeeping Platform — Backend Architecture & Build Plan

> **Audience:** the coding agent that will build the backend, phase by phase.
> **Status:** **FINAL v1.0 — all open questions resolved (see §0.1).** PLAN ONLY — nothing in this document has been built yet.
> **Reading order for the agent:** §0.1 (final decisions, wins over everything) → §23–§25 (billing/gateways: port from `../aichatbot`) → §21–§22 (extended features) → §1–§20 (base design). Where sections conflict, the later/higher-priority one in this order wins.
> **Scope of this document:** everything that must be added **on top of** the existing auth template in this repository (Laravel 13 + Inertia/React "hybrid" starter kit). Anything the template already ships is listed in §2 only so you know the extension points — **do not rebuild it**.
> **Product idea:** a multi-tenant cash-book / bookkeeping SaaS in the style of web.cashbook.in (ideas cloned, **not** its branding, logo, copy or assets). Small businesses record cash-in / cash-out entries, split across "books", with contacts, categories, payment modes, reports, team members and an AI assistant. Clients get a **30-day free trial**, then pay via **Paystack**, **Pesepay** or **ZB Gateway**. The operator (us) runs an **admin console** to manage clients, monitor sales and monitor the system.

Working name used below: **"the platform"**. Replace the product name globally later (`config('app.name')` / settings, never hard-code).

---

## 0. How to use this document (rules for the agent)

1. **Build backend first, one phase at a time (§16).** Do not start a phase until the previous phase's *Definition of Done* is met.
2. **Follow the template's conventions exactly** (§3). If a convention here conflicts with what you find in the code, the code wins — then tell the owner.
3. **Every feature is a Module** (`app/Modules/<Name>`, registered in `config/modules.php`) unless it is truly core. Modules must be switchable and their routes guarded by `module:<key>`.
4. **API-first.** Every capability is a versioned JSON endpoint under `/api/v1`. The React frontend (built later) and any future mobile app consume the same API. Add each endpoint to `resources/openapi/openapi.yaml` (the template has an `ApiDocumentationTest`).
5. **Tenant isolation and money correctness are the two things that must never be wrong.** Both have mandatory tests (§14).
6. Where this document says **[VERIFY]** the detail depends on a third party (payment-gateway docs, credentials, legal) — confirm it before coding; do not guess.
7. Where this document says **[DECISION]** the owner may want to change the default — implement the default behind a setting/config so it is cheap to change.

---

## 0.1 FINAL DECISIONS (resolves every open question — authoritative)

All `[DECISION]` markers and the question lists in §20, §22.1 and §26 are **closed with the answers below**. Implement these as **settings/config-driven defaults** so they stay cheap to change; do not ask again.

| # | Question | FINAL decision |
|---|---|---|
| 1 | Plans, limits, prices | Seed the **placeholder catalogue in §8.2** (Starter / Business / Pro + the full-access trial), prices in **USD** (base) with ZAR/ZWG derived by staff-set rates. All numbers editable in admin; owner tunes later. |
| 2 | Who is billed; trials | **The `Account` is billed** (per §23/§24, supersedes "per user"). **One trial per client**, 30 days, no card, anti-abuse via `trial_records` on normalised email (+ verified phone if collected). Admin can extend. |
| 3 | v1 currencies & gateways | **USD + ZAR** at launch. USD via **Pesepay / ZB / Paynow**, ZAR via **Paystack**. **ZWG** enabled only after a ZB sandbox test and a set rate. |
| 4 | Gateway credentials | Owner supplies sandbox + live keys (see "Owner actions" below). Keys live in `.env`; catalogue (enabled/name/logo/default) in settings, as in aichatbot. |
| 5 | Employee (data-operator) rules | Can add entries in assigned books; **edit/delete own entries only, within 24 h**; **totals hidden** by default (per-book toggle `can_view_totals`). |
| 6 | Client frontend hosting | **Separate React SPA on a sibling subdomain** (e.g. `app.<domain>`; admin on `admin.<domain>`), **Sanctum SPA cookie mode**, CORS + `SESSION_DOMAIN` configured; bearer tokens for future mobile. |
| 7 | Ask Coach | Ships as **beta, module disabled by default**; Sonnet-class model id read from settings at build time; per-plan monthly quota; metered in admin. |
| 8 | Live chat / support | **Tickets** (`support` module) + optional third-party chat widget embed (configurable snippet in settings). |
| 9 | Legal texts | Placeholders shipped (Terms/Privacy via existing `terms_version` mechanism); **owner supplies final text** before launch. |
| 10 | Product name / branding | Use `config('app.name')`/settings everywhere; working name stays "the platform"; **never reuse the reference product's brand or copy**. |
| 11 | ZiG/USD rate policy | **Manual rate entry**: admin-published daily reference rate + optional per-business override; the applied rate is **always snapshotted on the entry/invoice**. |
| 12 | Accounting firms timing | **Later (Phase 11)**; the Account model already supports `type = firm` from Phase 0 so nothing is retrofitted. |
| 13 | Firm pricing | **Graduated per active managed client + seats**. |
| 14 | Tax regimes | Tax codes are **data, not code**; ship an empty/generic preset (0 %, Exempt) plus a country-preset import; **owner supplies Zimbabwe (and any other) rates**; rates never hard-coded. |
| 15 | Bank feeds | **None at launch** — statement upload (CSV/Excel) only; `BankFeedProvider` interface built, no provider implemented until one is contracted. |
| 16 | WhatsApp/email inbound | Decided at Phase 12 start (needs Meta Business verification + inbound-mail provider); not blocking v1.0–v1.2. |
| 17 | Audit retention | **Retain indefinitely**; hash-chain verification endpoint for business admins and operators. |
| 18 | Paynow | **Keep** as a fourth, switchable gateway. |
| 19 | ZWG at launch | **No** — see #3. |
| 20 | Trial end behaviour | `billing.expired_behavior = read_only`: data readable and exportable, writes return **HTTP 402**. Free-plan fallback exists as a setting but is **off**. |
| 21 | Reusing aichatbot merchant accounts | **Assume the same merchant accounts**; reuse keys; **re-register webhook/return URLs** for the new domain with each provider before go-live (checklist item). |
| — | Employee→ other `[DECISION]`s in §5.2/§8.2/§8.3 | Defaults stated at each marker are final (e.g. proration = credit unused time as an invoice line; add-on packs allowed; overage = block at 100 %, warn at 80 %). |

### Owner actions (things the agent cannot decide or invent — needed before the matching phase)
| Needed by | Item |
|---|---|
| Phase 4 | Sandbox + live credentials: Pesepay (integration + encryption key), ZB Smile&Pay (API key/secret), Paynow (ID/key), Paystack (secret key); confirm the callback/return URLs can be registered for the new domain. |
| Phase 3 | Final plan names/prices/limits (or accept the placeholders). |
| Phase 6 | Tax code presets and VAT report layout for each launch country. |
| Pre-launch | Terms of Service, Privacy Policy, invoice/tax wording; product name, domain, logo. |
| Phase 9 | Anthropic API key (entered in the settings UI). |
| Phase 12 | Meta WhatsApp Business verification + inbound-email provider choice (only if Phase 12 is pursued). |

### Final build order (consolidated; supersedes §16 and §22/§25 tables where they differ)
| # | Phase | Source of truth |
|---|---|---|
| 0 | Foundations: `Currency`/`Money`/`AmountParser`, `CurrentBusiness` + `BelongsToBusiness`, idempotency middleware, 402 renderer, rate limiters, hash-chain helper, `FxService` skeleton; disable `notes`/`todos`; add `users` columns (no `account_type`) | §4, §5.5, §21.9, §24 |
| 1 | Tenancy: `businesses` (+ `account_id`), members, invitations (member accounts without trial), roles incl. `accountant`, provisioning hook in `AuthService::createAccountFor` | §5.1–5.2, §6.2, §23.8-B |
| 2 | Core bookkeeping: books, **money accounts, transfers, FX snapshot**, contacts, categories/chart, **tax codes**, tags, custom fields, entries, **hash-chained revisions**, attachments, filter DSL | §5.3–5.5, §6.4–6.5, §21.1, §21.3 |
| 3 | **Port billing core** from aichatbot (Account/Plan/Invoice/Trial, lifecycle commands, reminders, read-only lock, `account_billing_events`, entitlements) with a fake gateway | §23, §25 |
| 4 | **Port gateways** (Pesepay, ZB, Paynow, Paystack), catalogue, currencies (USD+ZAR; ZWG gated), webhook routes, maintenance exemption, `billing:poll-pending`, optional `manual` gateway | §23, §25 |
| 5 | Admin console: clients, payments console, plans/limits editor, sales analytics, announcements | §12 |
| 6 | Reports (incl. cash-flow, VAT, account statement), imports, rules engine, bulk edit | §9, §21.3, §21.7 |
| 7 | Recurring + reconciliation (deterministic) | §21.4, §21.5 |
| 8 | Coach (beta, disabled), help/changelog, support tickets | §10, §11 |
| 9 | AI assist (categorisation, receipt extraction, AI match assist) | §21.6 |
| 10 | Insights: forecasting, anomaly alerts, live FX refresh, scheduled transfers | §21.7, §21.1 |
| 11 | Firms / white-label portals + firm billing | §21.8 |
| 12 | Inbound channels (email/WhatsApp) + bank-feed provider if contracted | §21.2 |
| 13 | Hardening, perf (1 M entries; 100 k statement lines reconcile < 30 s), security review, runbooks, OpenAPI freeze, frontend hand-off | §14, §15, §18, §19 |
**Releases:** MVP = 0–5 + basic Phase 6 · v1.0 = +7, 8 · v1.1 = +9, 10 · v1.2 = +11 · v1.3 = +12.

### Agent kickoff checklist (do these first, in order)
1. Read this file top to bottom, then `C:\Users\eugem\Herd\aichatbot\app\Services\Billing\*` and `tests/Feature/Billing/*`.
2. Run `composer ci:check` on the clean template to record the baseline.
3. Start **Phase 0**; open a `docs/phase-0-notes.md`; after each phase write its notes file, update `resources/openapi/openapi.yaml`, and stop for owner review at the **MVP**, **v1.0**, **v1.1** release boundaries.
4. Never hard-code secrets, rates, tax rates, plan numbers or the product name.

---

## 1. Product summary (derived from the reference dashboard screenshots)

### 1.1 What the reference product does (feature inventory)

| Area | Observed in reference | Notes for our build |
|---|---|---|
| **Sign-up & onboarding** | Email sign-up → "Welcome" screen: *account ready, a fresh book was set up, common categories pre-loaded, 30-day free trial started — everything unlocked, no card needed* → "Add Your First Entry" | Auto-provision a Business + first Book + seed categories/payment modes + trial subscription on `Registered` (§6.2). |
| **Add Business** | Business name; **business category** (Agriculture, Construction, Education, Electronics, Financial Services, Food/Restaurant, Clothes/Fashion, Hardware, Jewellery, Healthcare & Fitness, Grocery/Kirana, Transport, Other); **business type** (second accordion); used "to personalize your business" | Taxonomy table drives pre-loaded categories (§5.3). Rename "Kirana" to a local equivalent (e.g. "Grocery / Tuck shop"). |
| **Multiple businesses** | Business switcher dropdown in top bar | A user can own/belong to many businesses (§5.1). |
| **Books ("Cashbooks")** | List of books with "Updated 5 minutes ago"; search by book name; "Add New Book" with suggestion chips (December Expenses, Account Book, Payable Book…) | Books group entries by purpose (sales, expenses, supplier, vehicle…). |
| **Book dashboard** | Totals: **Cash In / Cash Out / Net Balance**; search by remark or amount (`/` shortcut); **Cash In** (green) / **Cash Out** (red) buttons; empty-state "Add Your First Entry" | Totals are computed server-side (§5.4). |
| **Filters** | Duration (All time / Today / Yesterday / This month / Last month / custom), Types, Contacts, Members, Payment modes, Categories | One filter DSL shared by list, totals, reports, coach (§7.3). |
| **Entry form** | Date, time, **amount (accepts expressions like `100+200*3`)**, contact (search/select, add new inline, **bulk import from CSV**), remarks, category, payment mode (both manageable via ⚙), **attach up to 4 images/PDF**, **"Add more fields — Configure"** (custom fields), *Save* / *Save & Add New*; Cash-In/Cash-Out toggle inside the form | Server must evaluate the expression itself (§5.5). |
| **Contacts** | Name, optional mobile (country-code picker), type **Customer / Supplier** | Contact-wise balances & report. |
| **Bulk entries** | "Add Bulk Entries" button on the book | CSV/XLSX import wizard (§9.2). |
| **Reports** | "Export Transactions" drawer: tabs **All entries / Day-wise / Contact-wise / Category-wise / Payment-mode-wise**; live preview; **PDF settings**; Download PDF (Excel also advertised in help docs) | §9.1. |
| **Ask Coach (beta)** | AI chat: *"Ask anything about your business — insights, answers and charts from this business's books"*; scope selector (All books / one book); suggestion chips (*Summarize my business*, *Pie chart of category-wise breakdown*, *Trend of my daily balance this month*, *Compare this month with last month*, *How do I import entries in bulk?*); chat history list; floating "Ask Coach" button | §10. |
| **Business Team** | Roles: **Primary Admin** (full access) → **Admin** (full access) and **Employees** (data operators); "Invite your team" (set access, send invites); "View roles & permissions" | §5.2. |
| **Business Settings** | Business profile with **profile-strength meter** (e.g. 12.5 %, "8 of 10 fields incomplete"): name, address, staff size, category, sub-category, type…; "Settings" tab: **change Primary Admin** or **delete business** | §5.1. |
| **Subscription & Billing** | Free-trial banner ("30 days left, full access until <date>"), "Subscribe Now" link; *reference product pushes payment to its mobile app via QR — we do it on the web with our gateways* | §8. |
| **Others** | What's New (changelog, "New" badge), Help Docs (categories: Basics, Backup, Entry field, Category & payment mode, Filters, Reports, Business profile, Business team, Desktop/PC, Subscription, Passbook), Contact Us, Support chat bubble, keyboard-shortcuts icon, notification bell | §11. |
| **Backup** | Help-docs section "Backup" | Per-business data export + platform-level DB backups (template already has `backups` module). |

### 1.2 What we add that the reference does not show (the SaaS layer the owner asked for)

* Operator **admin console**: manage registered **clients**, their businesses, subscriptions, payments; monitor **sales** (MRR, revenue, conversion, churn) and **system health**.
* **Plans, trials, entitlements/limits** and **three payment gateways** (Paystack, Pesepay, ZB Gateway) + manual (bank/mobile-money proof) payments.
* Coupons, invoices/receipts, dunning, trial-expiry lifecycle.

---

## 2. What the template ALREADY provides (do not rebuild — extend)

Located in `C:\Users\eugem\Herd\cashbook` (Laravel `^13.17`, PHP `^8.3`, Inertia 3 + React 19 + Tailwind 4 + "tailux" UI kit, Fortify, Sanctum, Socialite, spatie/permission, spatie/backup, spatie/health, spatie/schedule-monitor, Pulse, Sentry/Flare, Pest, Larastan, Pint; Postgres via `.env.example`: `DB_CONNECTION=pgsql`).

| Capability | Where | How this plan uses it |
|---|---|---|
| Auth API (`/api/v1/auth/*`): register, login, logout, 2FA (TOTP + recovery), passkeys, magic link, social (Google/GitHub), forgot/reset password, email verification, confirm-password, session-or-token responses | `routes/api.php`, `routes/auth.php`, `app/Http/Controllers/Api/V1/Auth/*`, `AuthService`, `FortifyServiceProvider` | **Reuse as-is** for clients *and* staff. Only hook into `Registered` (§6.2). |
| Profile, avatar, device tokens (push), notifications (list/read/delete/unread-count), sessions list/revoke, social accounts, terms acceptance | `routes/api.php` | Reuse. Terms acceptance is used at checkout/registration. |
| **Admin user management**: list/show/create/update/suspend/block/reactivate/delete/restore, bulk ops, reset/set password, verify email, revoke sessions, disable 2FA, **export user data**, roles/permissions per user, **temporary elevation**, **impersonation (with read-only mode)** | `routes/api.php` (`admin/users/*`), `ImpersonationService`, `ElevationService`, `UserLifecycleService`, `UserDataExportService` | Staff-oriented. Clients get their own richer module (§12) that **calls these services** rather than duplicating them. |
| **Roles & permissions** (spatie): roles `super-admin`, `level1`…`level5`; permission registry in code (`config/permissions.php` + per-module in `config/modules.php`); `PermissionSeeder`/`RoleSeeder`; `Gate::before` super-admin bypass; `never_lent` list; IP allowlist; MFA enforcement | `config/permissions.php`, `app/Services/PermissionRegistry.php`, `RoleSeeder` | Platform (staff) RBAC. Add new permission groups (§12.4). **Tenant (business) roles are separate** (§5.2). |
| **Module system**: registry, per-module service provider loaded only if enabled, `module:<key>` middleware (404 when off), admin toggle, `Gate::before` denies disabled-module permissions | `config/modules.php`, `ModuleManager`, `ModuleServiceProvider`, `EnsureModuleEnabled`, `app/Modules/*` | **Every new feature = a module.** Pattern: `app/Modules/<X>/<X>ServiceProvider.php` + `routes/<x>.php` (copy `Todos`). |
| **DB-backed settings** (secrets never read back, audit-logged, per-group permission) | `config/settings.php`, `SettingsService`, `SettingsServiceProvider`, `settings` table | Gateway credentials, trial length, tax rate, AI model etc. are **settings definitions**, not `.env` (§8.6). |
| **Audit log** (`AuditLogService::record`), admin viewer API | `AuditLogService`, `audit_logs` | Record all admin/billing/ownership events (§13). |
| **Notification infra**: queued mail, in-app (DB) notifications, push tokens, Slack/Telegram/Twilio SMS/WhatsApp channels, `OpsAlertNotification`, `NotificationChannelResolver` | `app/Notifications/*`, `app/Services/NotificationChannelResolver.php` | Billing/trial emails + ops alerts (§11.3). |
| **Media/attachments** (polymorphic `Attachment`, upload endpoint, size/type settings, admin library, `config/media.php` → `attachable_models` currently empty) | `Media` module, `Attachment` model | Register `entry`, `business`, `payment_proof` etc. as attachable models. |
| System ops modules: Health, Backups, Maintenance, Monitoring (Pulse+Sentry), Queue monitoring, Schedule monitoring | `app/Modules/*` | Reuse; add custom checks (§13.4). |
| Security middleware: security headers, IP allowlist, MFA compliance, terms, password confirmation, rate limiters (`login`, `register`, `two-factor`, `password-reset`, `magic-link`, `passkeys`, `social`) | `app/Http/Middleware/*`, `FortifyServiceProvider` | Add named limiters for new endpoints. |
| Admin dashboard stats endpoint (`admin/dashboard-stats`), data-table component, settings pages, role-layout settings | `DashboardStatsController`, `resources/js/*` | Extend stats (§12.2). |
| Demo modules **Notes** and **Todos** | `app/Modules/Notes`, `Todos` | **Set `default_enabled => false`** (or delete) — they are not part of the product. |
| `demots/` | a standalone Vite + React + TS demo of the UI kit | Reference only for the later frontend phase; ignore for backend. |

**Template facts that affect the design (verified in the code):**

* Passwords/auth users are `App\Models\User` (bigint `id` PK, public `ulid`, soft deletes, `UserStatus` enum: `pending_verification|active|suspended|blocked|deactivated`). **Public identifiers are ULIDs** — all new models use `HasUlids` on a `ulid` column with a bigint PK, exactly like `User`/`Todo`/`Attachment` (route binding `{model:ulid}`).
* **Every user-creation path for customers fires Laravel's `Registered` event**: `AuthService::register()` (password sign-up) and `SocialAuthenticationService` (first social login). Magic-link sign-in reuses existing users. Admin-created users (`StoreUserController`) and `MakeSuperAdmin` are separate — **[VERIFY]** whether they fire `Registered`; they must set `account_type` explicitly (§4.1).
* `Gate::before` gives `super-admin` an unconditional bypass for **every** ability. Therefore **tenant access must never rely on Gate abilities alone** — it is enforced by membership middleware + policies that check the membership row first (§5.6). A super-admin sees client data only through the audited, read-only impersonation feature or the admin console endpoints.
* No Policy classes exist in the template (ownership checks are inline `abort_unless`). New tenant code **may introduce Policies** for business resources; keep controllers single-action invokables.
* Maintenance mode only exempts the maintenance endpoints (`bootstrap/app.php`). **Payment webhooks must be added to that exemption list** or payments will be silently dropped during maintenance (§8.7).
* Queue (`database`), session (`database`) and cache (`file`) drivers are dev defaults. Production needs Redis queues/cache (env already has Redis block) because webhooks, imports, exports and AI calls are queue-driven.
* `Todos` shows the canonical module pattern (provider loads `routes/todos.php`; web + `api/v1/...` groups both carry `module:todos`).

---

## 3. Conventions the agent must follow (copy the template)

* **Controllers:** single-action invokable, namespaced `App\Http\Controllers\Api\V1\<Area>\<Verb><Thing>Controller`, thin; logic in `app/Services/*` (or the module's own `Services` dir). **Form Requests** in `app/Http/Requests/Api/V1/...`; **API Resources** in `app/Http/Resources/Api/V1/...`; response envelope `{ "data": ... }`.
* **Models:** `#[Fillable([...])]` attribute style, `HasUlids` → `uniqueIds(): ['ulid']`, enums for statuses (`app/<Thing>Status.php` style), `casts()` method, PHPDoc `@property` blocks (Larastan level is enforced — `phpstan.neon`).
* **Permissions:** `<module>.<resource>.<action>`, declared in the module's `permissions` key in `config/modules.php` (labels grouped). Seeded idempotently; add migration for renames like `2026_09_19_180000_rename_permissions_to_core_namespace`.
* **Settings:** add rows to `config/settings.php` `definitions` + `group_permissions` (type, `secret`, `public`, optional `config` path override).
* **Audit:** `AuditLogService::record('<area>.<event>', $causer, $subject, $props)`; event names lowercase dotted (`billing.subscription.cancelled`).
* **Rate limiting:** named limiters in `FortifyServiceProvider` style.
* **Tests:** Pest feature tests under `tests/Feature/<Module>/`; `composer ci:check`, `pint`, `larastan` must pass at the end of every phase.
* **Money:** integers in minor units only (§5.5). **Never `float`.**
* **Time:** store UTC (`timestamptz`); business has an IANA `timezone`; "today / this month" filters are evaluated in the business timezone.
* **IDs in URLs:** ULIDs only.
* **Idempotency:** `Idempotency-Key` header supported on `POST` entries, payment initiation, imports.

---

## 4. Target system overview

```
                      ┌───────────────────────────── React client app (later phase) ─────────────────────────────┐
                      │  Marketing/pricing · Sign-up/login · Books/entries · Reports · Coach · Team · Billing    │
                      └───────────────┬─────────────────────────────────────────────────────────────────────────┘
                                      │  /api/v1  (Sanctum cookie-SPA or bearer token — both already supported)
┌─────────────────────────────────────▼─────────────────────────────────────────────────────────────────────────┐
│                               Laravel hybrid backend (this repo)                                              │
│                                                                                                               │
│  CORE (existing)     TENANT MODULES (new)                BILLING MODULES (new)         ADMIN MODULES (new)    │
│  auth, users,        businesses  (§5.1-5.2)              billing   (§8)                clients     (§12.1)    │
│  RBAC, audit,        cashbooks   (§5.3-5.5, §6)          gateways  (§8.5)              sales-analytics (§12.2)│
│  settings, media,    reports     (§9)                    (paystack | pesepay | zb)     plans-admin, coupons   │
│  notifications,      imports     (§9.2)                                                payments-console       │
│  health, backups     coach (AI)  (§10)                                                announcements, support │
│                      content (help docs, changelog)(§11)                                                      │
│                                                                                                               │
│  Queue workers: webhooks · renewals/dunning · imports · exports/PDF · AI coach · emails · metrics snapshots   │
│  Scheduler: trial reminders/expiry · renewals · metrics_daily · reconcile balances · purge exports            │
└───────────────┬───────────────────────────────────────────────┬─────────────────────────────┬────────────────┘
                │ PostgreSQL (shared schema, business_id scoping)│ Redis (cache/queue/locks)   │ Object storage (S3/local)
                └────────────────────────────────────────────────┴─────────────────────────────┴────────────────
        External: Paystack API · Pesepay API · ZB Gateway · Anthropic API (Coach) · SMTP · Sentry
```

### 4.1 Two kinds of accounts — IMPORTANT

The template's `users` table and RBAC are built for **staff** (roles `super-admin`, `level1`…). Our **clients** are also rows in `users` but must never be mistaken for staff.

* Add `users.account_type` enum `customer | staff` (default `customer`).
  * Set `customer` in the `Registered` listener path; admin "create user" / `MakeSuperAdmin` set `staff`.
  * Admin routes already require permissions clients never hold, but also enforce `account_type = staff` in the admin middleware group as defence in depth.
  * The existing `admin/users` list should **default-filter to staff**; customers are managed in the **Clients** module (§12.1).
* Add `users` columns: `country` (ISO-3166 alpha-2), `locale`, `last_seen_at` (throttled update), `onboarding_completed_at`, `last_business_id` (nullable FK), `signup_source` / `utm` (json), `trial_consumed_at` (anti-abuse, §8.3).
* Customers have **no spatie roles**. Their authority comes from business membership (§5.2).

### 4.2 Tenancy model — shared database, shared schema

* **Tenant = Business.** One Postgres database; every tenant table carries `business_id` (NOT NULL, indexed, first column of composite indexes).
* A **Client** (billing customer) = the user who owns ("Primary Admin") one or more businesses. Subscription belongs to the **client user**; entitlements cap what that user's businesses can do (§8.2). **[DECISION]** default = per-client subscription.
* Automatic scoping via trait `App\Models\Concerns\BelongsToBusiness` (global scope reading `app(CurrentBusiness::class)`), plus **explicit `where business_id`** in services (belt and braces). Jobs/commands that run outside a request must set the current business explicitly.
* Resolution: route prefix `/api/v1/businesses/{business:ulid}/…` + middleware `business.member` (loads membership, aborts 404 if not a member — never 403, to avoid leaking existence).
* A cross-tenant leakage test suite is **mandatory** (§14.1).

---

## 5. Domain model & data design (new tables)

Naming: snake_case plurals; PK `id` bigint; public `ulid` unique; `created_at/updated_at`; soft deletes where noted (`deleted_at`). All money columns end `_minor` (bigint). Postgres-specific features allowed (`jsonb`, partial indexes, `pg_trgm`, window functions, CHECK constraints).

### 5.1 Businesses (module `businesses`)

**`businesses`** — `ulid`, `owner_id` (FK users; current Primary Admin), `name`, `category_id`, `subcategory_id` (nullable), `business_type_id` (nullable), `address`, `city`, `country`, `staff_size` (enum buckets: 1, 2-5, 6-10, 11-50, 50+), `phone`, `email`, `tax_number`, `registration_number`, `currency` (ISO-4217, default from settings), `timezone` (IANA), `logo_attachment_id`, `profile_completeness` (smallint cache), `settings` jsonb (e.g. week start, number format), `deleted_at`.
* **Profile strength** (the "12.5 %, 8 of 10 fields incomplete" meter): computed from 10 weighted profile fields; expose `profile_strength` (0-100) and `incomplete_fields[]` on the resource.
* **Ownership transfer** ("change Primary Admin"): service `BusinessOwnershipService::transfer()` — target must be an existing Admin of the business; requires password confirmation; the **new owner's plan must allow the business** (entitlement check) or the transfer is refused with an explanatory error; audit-logged; both parties notified.
* **Delete business**: Primary Admin only, password confirmation, typed-name confirmation; **soft delete with grace period** (reuse `compliance.deletion_grace_period_days`); hard purge by scheduled command extending `accounts:purge-deactivated`.

**Reference taxonomies** (admin-editable, seeded): `business_categories` (`ulid`, `name`, `icon_key`, `sort`, `is_active`), `business_subcategories` (category_id…), `business_types` (Retailer, Distributor, Manufacturer, Service provider, Trader, Other), `category_templates` & `payment_mode_templates` (per business category: default entry categories / payment modes copied into a new business → "common categories are pre-loaded").

### 5.2 Team & roles (module `businesses`)

**`business_members`** — `business_id`, `user_id`, `role` enum `primary_admin | admin | employee`, `status` (`active|suspended|removed`), `invited_by`, `joined_at`, `removed_at`. `UNIQUE(business_id, user_id)`; **partial unique index** guaranteeing exactly one `primary_admin` per business.

**`book_members`** — `book_id`, `user_id`, `role` enum `admin | data_operator | viewer`. Employees only see books they are assigned to; admins/primary admin implicitly see all.

**`business_invitations`** — `ulid`, `business_id`, `email` and/or `phone`, `role`, `book_ids` jsonb (pre-assigned books), `token_hash`, `expires_at`, `accepted_at`, `revoked_at`, `invited_by`. Invite flow: email (and optional SMS/WhatsApp via existing channels) with signed link → accept (login or register) → membership created. Resend/revoke endpoints.

**Tenant permission matrix** (code-defined in `config/business_permissions.php`, **not** spatie — keeps tenant authz independent from staff RBAC):

| Capability | Primary Admin | Admin | Employee (data operator) |
|---|:-:|:-:|:-:|
| Business profile / settings | ✔ | ✔ (no delete/transfer) | ✖ |
| Delete business / transfer ownership / billing | ✔ | ✖ | ✖ |
| Manage team & invitations | ✔ | ✔ | ✖ |
| Create/rename/archive books | ✔ | ✔ | ✖ |
| Manage contacts, categories, payment modes, custom fields | ✔ | ✔ | contacts: create only |
| Add entries | ✔ | ✔ | ✔ (assigned books) |
| Edit/delete entries | all | all | **own entries only**, within a configurable window **[DECISION]** |
| See balances / totals | ✔ | ✔ | per-book toggle `can_view_totals` **[DECISION]** (reference restricts "data operators") |
| Reports / export / import | ✔ | ✔ | ✖ |
| Ask Coach | ✔ | ✔ | ✖ |
Implement as `BusinessAccess::can(User, Business, string $capability, ?Book $book = null)`; one place, fully unit-tested; policies delegate to it.

### 5.3 Bookkeeping reference data (module `cashbooks`)

* **`books`** — `ulid`, `business_id`, `name`, `description`, `archived_at`, `created_by`, `settings` jsonb, cached aggregates (`cached_in_minor`, `cached_out_minor`, `cached_entries_count`, `last_entry_at`) **[optimisation, §5.4]**, `deleted_at`. Unique `(business_id, lower(name))` among non-deleted.
  * Actions: create (with suggestion chips list endpoint), rename, duplicate (with/without entries), archive/unarchive, delete (soft, undo), **move/copy entries between books**.
* **`contacts`** — `ulid`, `business_id`, `name`, `phone_e164` (nullable; validate with libphonenumber), `type` enum `customer|supplier`, `notes`, `deleted_at`. Per-contact running balance (receivable/payable) derived from entries.
* **`categories`** — `ulid`, `business_id`, `name`, `kind` (`in|out|both`), `is_seeded`, `sort`, `archived_at`; unique `(business_id, lower(name))`.
* **`payment_modes`** — same shape as categories (Cash, Bank, EcoCash, OneMoney, Card, …; seeded per business-category template + currency/country).
* **`custom_fields`** — `ulid`, `business_id`, `book_id` (nullable = all books), `label`, `key`, `type` (`text|number|date|select|checkbox`), `options` jsonb, `required`, `sort`, `archived_at`. Values stored in `entries.custom` jsonb keyed by field ulid (validated against definitions). Max N fields per plan (entitlement).

### 5.4 Entries — the ledger (module `cashbooks`)

**`entries`**
| Column | Notes |
|---|---|
| `id`, `ulid` | |
| `business_id`, `book_id` | both NOT NULL (business_id denormalised for scoping/analytics) |
| `type` | smallint: `1 = cash_in`, `2 = cash_out` (enum `EntryType`) |
| `amount_minor` | bigint, `CHECK (amount_minor > 0)`; sign comes from `type` |
| `entry_at` | timestamptz — user-chosen date + time |
| `contact_id`, `category_id`, `payment_mode_id` | nullable FKs (nullOnDelete) |
| `remarks` | varchar(1000) |
| `custom` | jsonb |
| `source` | `manual|import|api|duplicate` ; `import_batch_id` nullable |
| `created_by`, `updated_by`, `deleted_by` | FKs users |
| `deleted_at` | soft delete (undo window; purge job) |

Indexes: `(book_id, entry_at DESC, id DESC) WHERE deleted_at IS NULL` (list + cursor pagination); `(business_id, entry_at)`; `(book_id, category_id)`, `(book_id, contact_id)`, `(book_id, payment_mode_id)`; **GIN trigram** on `remarks` (`CREATE EXTENSION pg_trgm`) for the "search by remark or amount" box; BRIN optional on `entry_at` for very large books.

* **Balance** = `SUM(CASE type WHEN 1 THEN amount ELSE -amount END)`. **No stored running balance** — compute with window functions (`SUM() OVER (ORDER BY entry_at, id)`) when a page needs a "balance after this entry" column, so edits/back-dated entries never corrupt history.
* **Cached aggregates on `books`** are updated inside the same DB transaction as every entry write (observer/service) for the book-list screen, and verified nightly by `cashbooks:reconcile-balances` (alerts via `OpsAlertNotification` on drift). The entry list/totals endpoint for a filtered view always aggregates live.
* **`entry_revisions`** — append-only: `entry_id`, `version`, `action` (`created|updated|deleted|restored|moved`), `changes` jsonb (before/after), `actor_id`, `ip`, `created_at`. (High-volume; **not** stored in `audit_logs`.)
* **Attachments**: reuse `Attachment` (`attachable_type='entry'`, register in `config/media.php`); enforce **max 4 per entry**, images/PDF only, size from media settings, plan storage quota.
* **Concurrency**: updates use optimistic locking (`updated_at`/`version` precondition, 409 on mismatch).
* **Undo delete**: soft delete + `POST …/entries/{entry}/restore` within `entries.undo_window_minutes` (config); hard purge job after retention.

### 5.5 Money & amount expressions

* All money = **integer minor units** + ISO currency. Currency exponent table (USD/ZAR/ZWG = 2, etc.) in one `Currency` helper; recommended package `brick/money`.
* JSON representation: `{ "amount_minor": 12345, "currency": "USD", "formatted": "123.45" }` (formatted for convenience; clients must not parse it).
* **Expression input**: the entry API accepts `amount` as a string such as `"100+200*3"` (UI shows `eg: 890 or 100+200*3`). Implement a **safe recursive-descent arithmetic parser** (`+ - * / ( )`, decimals) using BCMath — **never `eval`**. Reject empty/zero/negative/overflow; round half-up to the currency exponent; hard cap (e.g. 10^13 minor). The frontend may preview, but the server is authoritative. Return the evaluated `amount_minor`.
* **AMENDED by §21.1:** a business has one **base currency**, but money **accounts** may each hold their own currency (USD, ZiG, mobile money…). Every entry stores its amount in the account currency plus an FX snapshot into the base currency. Changing the base currency after entries exist still requires an explicit admin "re-denominate" operation.

### 5.6 Authorization layering (in order)
1. `auth:sanctum` → 2. user active & terms accepted (existing) → 3. `business.member` (membership exists, status active, business not soft-deleted) → 4. `subscription.writable` on **mutating** verbs (§8.4) → 5. `BusinessAccess::can(...)` policy/capability → 6. entitlement check for plan-gated features (`entitled:<feature>`).
Staff/super-admin **do not** pass step 3 by Gate bypass; admin-console endpoints are a separate route group.

---

## 6. Client-facing API (v1) — tenant modules

> Prefix `/api/v1`. `{b}` = business ulid. All list endpoints: cursor pagination (`?cursor=&limit=`), `Idempotency-Key` on POSTs that create. Verb/permission shown as capability from §5.2.

### 6.1 Account & onboarding (extend core)
| Method & path | Purpose |
|---|---|
| `GET /me/context` | user + memberships (businesses, roles) + current subscription/entitlements summary + onboarding state + `last_business` — one call for app bootstrap |
| `POST /me/onboarding/complete` | mark onboarding finished |
| `PUT /me/last-business` | remember the selected business (top-bar switcher) |
| `DELETE /me` | self-delete → existing deactivation flow; blocked while user is sole Primary Admin of a business with other members (must transfer or delete) |
| `GET /me/export` | client self-service data export (extend `UserDataExportService` to include businesses/books/entries) |

### 6.2 Provisioning on sign-up (`ProvisionNewClient` action)
Listener on `Illuminate\Auth\Events\Registered` (queued **after-commit**, idempotent, safe to re-run):
1. Set `account_type=customer`, capture `country` (from request/GeoIP header, optional), `signup_source`.
2. Create **Business** (name = user's name by default, as the reference does; editable later), user = `primary_admin`, currency/timezone from settings/country.
3. Create first **Book** ("Business Book") + copy seeded categories & payment modes from the template matching the business category (default "Other").
4. Create **trial subscription** (§8.3) — no card.
5. Fire notifications: welcome email, trial-started in-app notice.
6. Audit: `client.provisioned`.
Failure must not block sign-up; a `clients:reprovision {user}` artisan command repairs half-provisioned accounts.

### 6.3 Businesses & team
| Method & path | Capability |
|---|---|
| `GET /businesses`, `POST /businesses` (name, category, type; creating more than plan allows → 402/403 `entitlement_exceeded`) | any / entitlement `businesses.max` |
| `GET/PATCH /businesses/{b}` (+ `profile_strength`) | admin |
| `POST /businesses/{b}/logo`, `DELETE …/logo` | admin |
| `POST /businesses/{b}/transfer-ownership`, `DELETE /businesses/{b}` | primary admin (+ password confirm) |
| `GET /businesses/{b}/members`, `PATCH …/members/{m}` (role/status), `DELETE …/members/{m}` | admin |
| `POST /businesses/{b}/invitations`, `GET`, `POST …/{i}/resend`, `DELETE …/{i}` | admin; entitlement `members.max` |
| `POST /invitations/accept` (token) | invitee |
| `GET /businesses/{b}/roles` | static role/permission matrix for the "View roles & permissions" screen |
| `GET /business-taxonomy` | categories/sub-categories/types for the Add-Business form |

### 6.4 Books, contacts, categories, payment modes, custom fields
Under `/businesses/{b}/…`:
* `books` — `GET` (with totals + `updated_at` for the card list, `?search=`), `POST`, `GET/PATCH/DELETE {book}`, `POST {book}/duplicate`, `POST {book}/archive|unarchive`, `GET/PUT {book}/members` (book-level access), `GET /book-suggestions` (chips).
* `contacts` — CRUD, `?search=&type=`, `POST contacts/import` (§9.2), `GET contacts/{c}/summary` (balance, last entry).
* `categories`, `payment-modes` — CRUD, archive, reorder (`PUT …/order`); deleting a used item → archive or reassign (`?reassign_to=`).
* `custom-fields` — CRUD, reorder (entitlement `custom_fields.enabled`).

### 6.5 Entries
| Method & path | Notes |
|---|---|
| `GET /businesses/{b}/books/{book}/entries` | filter DSL §7.3 + `?q=` (remark trigram / exact amount) + cursor; returns rows + optional `balance_after` |
| `GET …/entries/summary` | same filters → `{cash_in, cash_out, net, count}`; powers the three header tiles |
| `POST …/entries` | body: `type`, `amount` (expression), `entry_at`, `contact_id`/`contact` (inline create), `remarks`, `category_id`, `payment_mode_id`, `custom{}`, `attachment_ids[]≤4`; `Idempotency-Key` |
| `GET/PATCH/DELETE …/entries/{e}` | PATCH uses optimistic lock; DELETE = soft |
| `POST …/entries/{e}/restore`, `GET …/entries/{e}/revisions` | |
| `POST …/entries/bulk` (`action`: `delete|move|copy|set_category|set_payment_mode`, `ids[]` or filter) | capped, queued above N rows |
| Quick-add: same POST — "Save & Add New" is a client concern | |

### 6.6 Notifications, search, misc
Reuse existing notification endpoints. `GET /businesses/{b}/search?q=` (books, contacts, entries) optional.

### 6.7 Rate limits (add named limiters)
`entries.write` (e.g. 120/min/user), `imports` (5/hour/business), `exports` (20/hour/business), `coach` (per-plan monthly quota + 20/min), `webhooks` (generous, per IP + signature-gated), `invitations` (30/hour/business).

---

## 7. Query layer

### 7.1 Services
`EntryService` (create/update/delete/restore/move/copy; transactional; updates book aggregates; writes revisions), `EntryQuery` (builds filtered Eloquent/DB queries from the DSL), `LedgerSummaryService` (totals/breakdowns — shared by dashboard, reports, Coach), `AmountParser`, `BookService`, `ContactService`, `BusinessProvisioner`, `BusinessAccess`.

### 7.2 Performance rules
* Never load all entries into PHP — aggregate in SQL; stream/chunk for exports (`cursor()`/`lazy()`).
* Every list endpoint is index-backed; add `EXPLAIN` checks to the perf test (§14.3).
* Target: book with **1 M entries** lists page 1 in < 200 ms; summary in < 300 ms.

### 7.3 Filter DSL (shared by entries list, summary, reports, Coach tools)
```
duration:  all_time | today | yesterday | this_month | last_month | this_year | custom(from,to)   (evaluated in business tz)
types:     [in,out]
contacts:  [contact_ulid…]          members: [user_ulid…] (created_by)
payment_modes: […]                  categories: […]   (+ "none" sentinel for uncategorised)
q:         free text (remarks) or numeric (amount)
amount:    {min,max}                sort: entry_at|amount  dir: asc|desc
```
Implemented once in `EntryFilter` (FormRequest-validated, immutable value object).

---

## 8. Billing, plans, trials & payment gateways (modules `billing`, `gateways`)

> **SUPERSEDED IN PART BY §23.** The payment gateways (Paystack, Pesepay, ZB Smile&Pay, Paynow) and the core billing flow are **already implemented** in the sibling project `C:\Users\eugem\Herd\aichatbot` on this same template. Wherever §8 / §12.3 / §21.8 / §22 Phases 3–4 conflict with §23, **§23 wins**: the agent must **port and generalise that code**, not design it again. §8 remains useful as the list of *gaps* that aichatbot does not cover (see §23.7).

### 8.1 Concepts
`Plan` → `PlanPrice` (per currency & interval) → `Subscription` (per client) → `Invoice` → `Payment` (via a `Gateway`). Trial is a **subscription state**, not a plan.

### 8.2 Plans & entitlements
**`plans`** — `code` (unique), `name`, `description`, `sort`, `is_public`, `is_active`, `limits` jsonb, `features` jsonb.
**`plan_prices`** — `plan_id`, `currency`, `interval` (`month|year`), `amount_minor`, `gateway_plan_codes` jsonb (e.g. `{"paystack":"PLN_xxx"}`), `is_active`. A price per currency lets Zimbabwean customers pay in USD or ZWG and others in ZAR etc. **[VERIFY]** which currencies each gateway account actually supports.

Suggested limit/feature keys (final numbers are a **[DECISION]**; seed a placeholder catalogue editable in admin):
| Key | Trial (full) | Starter | Business | Pro |
|---|---|---|---|---|
| `businesses.max` | 3 | 1 | 3 | 10 |
| `books.max_per_business` | unlimited | 3 | 20 | unlimited |
| `members.max_per_business` | 5 | 1 | 5 | 25 |
| `entries.max_per_book` | unlimited | 2 000 | unlimited | unlimited |
| `storage_mb` | 500 | 100 | 1 000 | 5 000 |
| `features.attachments` / `custom_fields` / `bulk_import` / `reports_pdf` / `reports_excel` | ✔ | partial | ✔ | ✔ |
| `coach.messages_per_month` | 50 | 0 | 200 | 1 000 |
`EntitlementService::for(User $owner): Entitlements` — resolves the effective limits from the live subscription (+ admin overrides, §12.1); `->allows('features.bulk_import')`, `->remaining('members.max_per_business', $business)`. Cached per request. Violations throw `EntitlementExceeded` → HTTP **402** with `{code:"entitlement_exceeded", limit, upgrade_url}`.
**Downgrade/expiry never deletes data**: it only blocks *creating* beyond limits.

### 8.3 Subscription lifecycle & free trial
**`subscriptions`** — `ulid`, `user_id` (client), `plan_id`, `plan_price_id`, `status`, `currency`, `interval`, `trial_ends_at`, `current_period_start/end`, `cancel_at_period_end`, `cancelled_at`, `grace_ends_at`, `auto_renew`, `gateway`, `gateway_customer_ref`, `gateway_subscription_ref`, `default_payment_method_id`, `is_comped` (admin-granted), `override_limits` jsonb (admin), `meta` jsonb. Partial unique index: one *live* subscription per user.
**`subscription_events`** — append-only state history (`from`, `to`, `reason`, `actor`) — the source of truth for churn/MRR analytics.

State machine (`SubscriptionStatus` enum + `SubscriptionStateMachine` service; every transition recorded + audited + notified):
```
trialing ──pay──▶ active ──renewal fails──▶ past_due ──grace ends──▶ expired
    │                │  ▲                       │ pay                    │ pay
    │ trial ends     │  └───────── pay ─────────┘                        ▼
    └───────────────▶ expired ◀───────────────────────────────────────  active
active ──cancel──▶ (cancel_at_period_end) ──period ends──▶ cancelled ──resubscribe──▶ active
```
* **Trial**: length from setting `billing.trial_days` (default **30**, matches reference), starts on provisioning, **no card**, all features unlocked, one trial per client: guard with `users.trial_consumed_at` plus normalised-email and (if captured) verified-phone dedupe **[DECISION]**; admin can extend.
* **Reminders** (scheduler `billing:trial-reminders`, daily): T-7, T-3, T-1, T-0 → email + in-app. UI banner data from `GET /billing/subscription` (`days_left`, `full_access_until`).
* **Expired / unpaid behaviour ("read-only lock")**: business data stays readable and **exportable**; mutating tenant endpoints return **402** `subscription_required` via `subscription.writable` middleware (exceptions: export, billing, account endpoints, deleting own data). Grace period setting `billing.grace_days` (default 3) after a failed renewal.
* **Plan change**: upgrade = immediate with proration credit; downgrade = at period end; both produce invoices (proration kept simple: credit unused time as invoice line **[DECISION]**).
* **Resubscribe** after cancel/expiry: new period starting now.

### 8.4 Client billing API
| Method & path | Purpose |
|---|---|
| `GET /billing/plans` (also public: `GET /public/plans`, cacheable, for the pricing page) | plans + prices + features, `?currency=` |
| `GET /billing/subscription` | status, trial info, current plan, usage vs limits, next invoice, payment method |
| `POST /billing/checkout` | `{plan_price_id, gateway, coupon?, method?, return_url}` → creates open Invoice + Payment(initiated) and returns `{payment_ulid, redirect_url | instructions | client_secret}` (gateway-specific) |
| `GET /billing/payments/{payment}` | poll status (client returns from gateway and polls; **never trust the client redirect as proof of payment**) |
| `POST /billing/payments/{payment}/proof` | upload proof for manual payments (attachment) |
| `POST /billing/subscription/cancel` / `resume` / `change-plan` | |
| `GET /billing/invoices`, `GET /billing/invoices/{i}`, `GET …/{i}/pdf` | |
| `GET/DELETE /billing/payment-methods`, `PUT …/default` | saved cards (tokens) where gateway supports |
| `POST /billing/coupons/validate` | |
| `GET/PUT /billing/details` | billing name/address/tax id (snapshotted onto invoices) |

### 8.5 Payment gateway abstraction (module `gateways`)
```php
interface PaymentGateway {
    public function key(): string;                       // 'paystack' | 'pesepay' | 'zb' | 'manual'
    public function supports(string $currency, string $method): bool;
    public function supportsRecurring(): bool;           // card-on-file auto-renew?
    public function initiate(Payment $payment, CheckoutContext $ctx): InitiationResult; // redirect url / ussd prompt / form fields
    public function verify(Payment $payment): VerificationResult;                       // server-to-server status check
    public function parseWebhook(Request $request): ?WebhookEvent;                       // verifies signature, normalises event
    public function charge(Payment $payment, PaymentMethod $saved): ChargeResult;        // optional, recurring
    public function refund(Payment $payment, int $amountMinor, string $reason): RefundResult; // optional
}
```
`GatewayManager` resolves adapters; **enabled gateways, ordering, supported currencies/methods and credentials are admin settings** (group `gateways`, permission `billing.gateways.manage`, secrets write-only per `SettingsService`). `GET /billing/gateways` returns only enabled ones valid for the client's currency.

**Payment state machine:** `initiated → pending → succeeded | failed | cancelled | expired`; `succeeded → partially_refunded | refunded`. Only **`PaymentConfirmationService::confirm()`** may move a payment to `succeeded` — it is **idempotent**, wraps in a DB transaction with a row lock, re-verifies amount + currency + reference against our own records, marks invoice paid, activates/renews subscription, sends receipt, writes audit/events. Webhooks, the verify-poll endpoint and the reconcile job all call it.

**Provider notes** (the adapter contract is fixed here; provider specifics **[VERIFY]** against current official docs and merchant onboarding before coding each adapter):
1. **Paystack** — redirect checkout via *Initialize Transaction*; confirm with *Verify Transaction*; webhooks signed with `x-paystack-signature` (HMAC-SHA512 of the raw body using the secret key); amounts in subunits; card authorisation tokens enable **auto-renewal** (`supportsRecurring = true`); can map to Paystack Plans/Subscriptions but prefer **our own scheduler + `charge()` with saved authorisation** so renewal logic is gateway-agnostic. Currency/country availability depends on the merchant's account **[VERIFY]**.
2. **Pesepay** — Zimbabwe-focused (mobile money such as EcoCash/OneMoney/InnBucks, and cards). Integration uses merchant integration key + encryption key, a result/callback URL and a return URL, with server-side status polling by reference. Treat as **non-recurring** (customer approves each payment) → renewals are *invoice + pay link*, not auto-debit. **[VERIFY]** exact endpoints, encryption scheme, sandbox, supported currencies (USD/ZWG), webhook/callback authenticity mechanism.
3. **ZB Gateway** (zbnet.zb.co.zw) — bank card gateway of ZB Bank. **No public specification was reviewed for this plan.** **[VERIFY]** obtain merchant docs/sandbox credentials from ZB first; implement behind the same interface; if it is a hosted-page + return/notify-URL model, it behaves like Pesepay (non-recurring, verify by reference).
4. **Manual** (`manual` gateway) — bank transfer / mobile-money send-money: client submits reference + proof upload → payment `pending_review` → admin approves/rejects in the Payments Console (§12.3) → `confirm()`. Essential fallback in this market.

### 8.6 Gateway settings (add to `config/settings.php`)
Group `gateways` (permission `billing.gateways.manage`): per gateway `enabled`, `mode` (`sandbox|live`), `display_name`, `currencies` (csv), credential keys (**secret: true**), webhook secret (secret), plus global `billing.trial_days`, `billing.grace_days`, `billing.tax_rate_percent`, `billing.tax_label`, `billing.invoice_prefix`, `billing.default_currency`, `billing.support_email`. Show each gateway's **webhook URL** in the admin UI.

### 8.7 Webhooks & reliability
* Routes (no auth, outside `web`): `POST /api/v1/webhooks/{gateway}` → `WebhookController` → stores **`webhook_events`** row first (`gateway`, `event_id`/derived idempotency key, `payload`, `signature_valid`, `status`, `attempts`, `error`, `processed_at`; `UNIQUE(gateway,event_id)`), returns **200 quickly**, processes in a queued job.
* **Add `api/v1/webhooks/*` to the `preventRequestsDuringMaintenance` exception list** in `bootstrap/app.php`.
* Verification failure → 400/401, logged, counted in metrics, ops alert on spikes.
* **Reconciliation job** (`payments:reconcile`, every 10 min): finds `pending` payments older than N minutes and calls `verify()`; expires stale ones.
* **Dunning** (`billing:run-renewals`, hourly): for subscriptions renewing within X days → create invoice (+ notify); if recurring-capable and a saved method exists → `charge()`; on failure → `past_due`, retry schedule (day 1, 3, 5), then `expired` after grace. Non-recurring gateways: reminder emails with pay link at T-7/T-3/T-1.
* All gateway HTTP calls: timeouts, retries with backoff on idempotent calls, logging with **secret redaction**, circuit-breaker flag surfaced in health checks.

### 8.8 Billing tables (summary)
* **`invoices`**: `ulid`, `number` (gap-free per-year sequence via locked counter row, e.g. `INV-2026-000123`), `user_id`, `subscription_id`, `status` (`draft|open|paid|void|uncollectible|refunded`), `currency`, `subtotal_minor`, `discount_minor`, `tax_minor`, `total_minor`, `coupon_id`, `period_start/end`, `due_at`, `paid_at`, `billing_details` jsonb snapshot, `pdf_path`. **`invoice_items`**: description, qty, unit_minor, total_minor, kind (`plan|proration|credit|adjustment`).
* **`payments`**: `ulid`, `invoice_id`, `user_id`, `gateway`, `method` (`card|ecocash|onemoney|innbucks|bank_transfer|…`), `status`, `amount_minor`, `currency`, **`reference`** (ours, sent to gateway, `UNIQUE(gateway, reference)`), `gateway_transaction_id`, `fees_minor`, `failure_code/message`, `raw` jsonb (redacted), `initiated_at`, `confirmed_at`, `ip`, `confirmed_by` (manual approvals).
* **`refunds`**, **`payment_methods`** (token encrypted via `encrypted` cast; brand/last4/exp), **`coupons`** (`code`, `type` percent|fixed, `value`, `currency` for fixed, `max_redemptions`, `per_user_limit`, `valid_from/until`, `applies_to_plans` jsonb, `duration` once|repeating|forever), **`coupon_redemptions`**, **`webhook_events`**, **`billing_counters`** (invoice sequence).
* Invoice PDFs generated on payment success (queue), stored via filesystem disk; receipts emailed.

---

## 9. Reports, exports & imports (modules `reports`, `imports`)

### 9.1 Reports (the "Export Transactions" drawer)
* Report types: `all_entries`, `day_wise`, `contact_wise`, `category_wise`, `payment_mode_wise` (+ per-book and **business-wide** variants). Formats: **PDF** and **Excel (.xlsx)**; CSV optional.
* `GET /businesses/{b}/reports/preview` → JSON for the live preview (totals header: Total Cash In / Total Cash Out / Final Balance, entry count, rows) — **same filters as §7.3**.
* `POST /businesses/{b}/reports` → creates a **`report_requests`** row (`ulid`, `type`, `format`, `filters`, `pdf_settings`, `status`, `file_path`, `expires_at`, `created_by`); small reports render synchronously, large ones via queue → notification + `GET …/reports/{r}/download` (signed, expiring).
* **PDF settings** (per user/business): which columns to show (remark, contact, category, mode, entered-by, balance), paper size/orientation, logo/header/footer text, date format.
* Libraries (suggested): `barryvdh/laravel-dompdf` (simple) or `spatie/laravel-pdf` (Chromium, better layout) for PDF; `openspout/openspout` or `maatwebsite/excel` for streaming xlsx. Entitlement-gated (`features.reports_pdf|reports_excel`).
* Retention: delete generated files after `reports.retention_days` (scheduler).

### 9.2 Bulk import
* `POST /businesses/{b}/books/{book}/imports` (multipart CSV/XLSX, size/row caps by plan) → `import_batches` row (`ulid`, `kind` entries|contacts, `file`, `status` `uploaded|mapped|validating|ready|importing|done|failed`, counts, `errors_path`).
* Wizard API: `GET …/imports/{i}` (detected headers + sample rows), `PUT …/{i}/mapping` (column → field; date format; type column vs separate in/out columns), `POST …/{i}/validate` (async; returns per-row errors downloadable as CSV), `POST …/{i}/commit` (async, chunked, transactional per chunk, idempotent), `DELETE` (cancel / **undo whole batch** via `import_batch_id`).
* Unknown contacts/categories/payment modes: create-on-import option (flag).
* Contacts CSV import (`POST /contacts/import`) mirrors it. Provide downloadable **sample templates**.
* Duplicate detection (same date+amount+remark+contact) → warn, skip-or-keep option.

---

## 10. "Ask Coach" — AI assistant (module `coach`, default **disabled**, beta flag)

* **Purpose:** natural-language insights/charts over *one business's* books (scope: all books or one).
* **Tables:** `coach_conversations` (`ulid`, `business_id`, `user_id`, `title`, `book_id` nullable), `coach_messages` (`conversation_id`, `role`, `content` jsonb blocks [text | chart | table], `tool_calls` jsonb, `input_tokens`, `output_tokens`, `model`, `latency_ms`), `coach_usage` (`business_id`, `month`, `messages`, `tokens`).
* **Endpoints:** `GET /businesses/{b}/coach/conversations`, `POST …/conversations`, `GET/DELETE …/conversations/{c}`, `POST …/conversations/{c}/messages` (SSE stream, or queued + poll), `GET …/coach/suggestions` (the chips).
* **Design (safety-critical):**
  * Use the **Anthropic Messages API with tool use** (default model configurable in settings; use the current Claude Sonnet-class model id from the `claude-api` skill — do not hard-code from memory). Server holds the key (settings secret `coach.api_key`).
  * The model gets **only read-only, tenant-scoped, parameterised tools** implemented on top of `LedgerSummaryService`/`EntryQuery`: `get_summary`, `breakdown_by(category|contact|payment_mode|day|month)`, `compare_periods`, `top_entries`, `search_entries`, `list_books`, `help_article_search`. **No raw SQL, no write tools, no cross-business access** — `business_id` is injected server-side from the route, never taken from model output.
  * **Entry remarks/contact names are untrusted user data** → fenced in the prompt as data and never treated as instructions (prompt-injection hardening); tool results are size-capped.
  * Charts: the model returns a **chart spec** (type, series, labels) validated against a JSON schema; frontend renders it. Never HTML.
  * Quotas: per-plan `coach.messages_per_month`; per-user rate limit; max tool iterations; max tokens; cost metering per business in `coach_usage` (shown in admin).
  * Privacy: no entries leave the system except the tool results needed for the answer; setting to disable Coach per business; log prompts/tool calls for support **without** storing the API key; honour data deletion.

---

## 11. Content, notifications & support (module `content`, extend notifications)

### 11.1 Help docs & What's New
* `help_categories` (`slug`, `title`, `sort`), `help_articles` (`slug`, `category_id`, `title`, `body_md`, `is_published`, `sort`, `search_vector` tsvector). Public read API `GET /public/help`, `GET /public/help/{slug}`, `GET /public/help/search?q=` (Postgres full-text); admin CRUD (permission `content.manage`). Seed starter articles mirroring the reference categories (Basics, Backup, Entry field, Category & payment mode, Filters, Reports, Business profile, Business team, Desktop/PC, Subscription).
* `changelog_entries` (`title`, `body_md`, `published_at`, `badge`), `GET /whats-new` (+ `unread` flag per user via `user_changelog_reads`) → drives the "New" badge.
* Used by Coach tool `help_article_search` ("How do I import entries in bulk?").

### 11.2 Contact Us / Support
* `support_tickets` (`ulid`, `user_id`, `business_id?`, `subject`, `status`, `priority`, `assigned_to`), `support_messages` (+attachments). Client: `POST /support/tickets`, list, reply. Admin: inbox with assign/status/canned replies, "impersonate (read-only)" shortcut. **[DECISION]** a hosted chat widget (Crisp/Tawk/etc.) may replace the live-chat bubble; tickets still recommended.

### 11.3 Notification catalogue (queue, per-user preferences)
Client: welcome, email verification (exists), trial started/ending(7/3/1)/expired, payment receipt, payment failed, renewal upcoming, subscription cancelled/resumed, invitation received, member joined, ownership transferred, import finished/failed, report ready, entitlement limit reached. Operator (ops channel): gateway webhook failures, failed-payment spike, reconciliation drift, queue backlog, Coach cost anomaly, new high-value subscription (optional Slack/Telegram via existing channels).

---

## 12. Admin console (operator) — modules `clients`, `sales-analytics`, `billing-admin`, `announcements`

All under `/api/v1/admin/…`, middleware `['auth:sanctum','staff','ip.allowlist','can:<perm>']`, every mutation audit-logged, destructive ones require `api.password.confirm`. (Admin UI pages are built later as Inertia pages following the existing `resources/js/pages/admin/*` pattern; the API below is the backend deliverable.)

### 12.1 Client management (the owner's explicit requirement)
`GET /admin/clients` — server-side search/filter/sort/export: name, email, phone, country, **subscription status** (`trialing|active|past_due|expired|cancelled|comped`), plan, **trial ends in N days**, signup date range, last active, # businesses, # members, # entries, lifetime revenue, source/UTM, tags.
`GET /admin/clients/{user}` — profile; businesses (+ members, books, entry counts, storage); **subscription & entitlement view**; invoices & payments; usage vs limits; sessions/devices; Coach usage; support tickets; audit trail for this client; internal **notes**.
Actions (each audited): edit profile · **extend trial** (days, reason) · **grant/comp plan** (until date) · change plan · set **limit overrides** · cancel/refund/void · mark invoice paid manually · suspend / block / reactivate / delete / restore (delegating to `UserLifecycleService`) · reset password / force logout / revoke sessions · verify email · **impersonate (read-only by default)** (delegating to existing `ImpersonationService`) · **export client data** · send in-app/email message · merge duplicate accounts (v2) · transfer business ownership on the client's behalf (with consent record) · add/remove **tags** · add **note**.
Bulk: suspend/reactivate/extend-trial/send-message/export CSV.
Tables: `client_notes` (`user_id`, `author_id`, `body`, `pinned`), `client_tags` + pivot.
Also `GET /admin/businesses` & `/admin/businesses/{b}` (cross-tenant oversight: owner, plan, members, books, size, status, last activity; actions: freeze/unfreeze, restore deleted, view audit). **Entry-level data is not browsable by default** (privacy) — only via audited read-only impersonation.

### 12.2 Sales & system monitoring dashboards (`sales-analytics`)
Nightly + on-demand snapshots into **`metrics_daily`** (`date`, `metric`, `dim_plan`, `dim_gateway`, `dim_currency`, `dim_country`, `value`) so charts are cheap; live cards read last snapshot + today delta.
Metrics: **Revenue** (gross, net of fees, refunds) by day/week/month, gateway, plan, currency, country · **MRR / ARR / ARPU / LTV** (MRR derived from active subscriptions normalised to monthly; multi-currency reported per-currency **and** converted via admin-maintained `exchange_rates` table **[DECISION]**) · new signups, activated (first entry), **trial → paid conversion** funnel (signup → first entry → invited member → checkout started → paid), trials ending soon, **churn** (logo & revenue), expansions/downgrades, failed-payment rate & recovery rate, refunds, coupon usage, pending manual payments · product usage: DAU/WAU/MAU, entries/day, businesses/books created, storage used, import/report counts, Coach usage & cost · cohort retention (signup month × month N).
Endpoints: `GET /admin/analytics/overview`, `/revenue`, `/subscriptions`, `/funnel`, `/cohorts`, `/usage`, `/gateways` (success rate, latency, failures by reason) with `?from&to&group_by`; `GET /admin/analytics/export`. Extend the existing `DashboardStatsController` for headline tiles.
System monitoring reuses Health/Pulse/Queue/Schedule modules and adds the custom checks in §13.4.

### 12.3 Billing administration (`billing-admin`)
* **Plans**: CRUD plans, prices per currency, limits/features editor, publish/unpublish, sort; plan changes never mutate existing subscriptions' *price* (grandfathering) unless explicitly migrated (`POST /admin/plans/{p}/migrate`).
* **Coupons**: CRUD, redemptions report.
* **Payments Console**: list/filter all payments (gateway, status, method, date, amount, client), detail with redacted raw payload & timeline, **retry verify**, **approve/reject manual payment (view proof)**, **refund** (full/partial → gateway `refund()` or manual), mark chargeback, webhook events inbox with replay (`POST /admin/webhook-events/{e}/replay`).
* **Invoices**: list/search, void, credit note, resend, regenerate PDF.
* **Gateways settings** page → settings group `gateways` (test-connection button calls a harmless gateway endpoint; shows webhook URLs and last webhook received time).
* **Tax/exchange rates**: `exchange_rates` CRUD.

### 12.4 New permission groups (add to module `permissions` arrays; seed; extend `level1` defaults conservatively)
| Group | Permissions |
|---|---|
| Clients | `clients.view`, `clients.update`, `clients.moderate`, `clients.billing_override` (extend trial/comp/limits), `clients.impersonate` (maps to existing impersonation), `clients.export`, `clients.delete`, `clients.notes` |
| Billing | `billing.plans.manage`, `billing.coupons.manage`, `billing.payments.view`, `billing.payments.approve`, `billing.payments.refund`, `billing.invoices.manage`, `billing.gateways.manage`, `billing.exchange_rates.manage` |
| Analytics | `analytics.sales.view`, `analytics.usage.view`, `analytics.export` |
| Content | `content.help.manage`, `content.changelog.manage` |
| Support | `support.tickets.view`, `support.tickets.manage` |
| Announcements | `announcements.manage` |
| Coach admin | `coach.settings.manage`, `coach.usage.view` |
Add `billing.*`/`clients.billing_override`/`clients.impersonate`/`billing.payments.refund`/`billing.gateways.manage` to `never_lent` (financial/privileged — must not be lendable via elevation). Add suggested staff roles: **Finance** (billing + analytics view), **Support** (clients.view/moderate + tickets) — as role seeds editable in UI.

### 12.5 Announcements
`announcements` (`title`, `body`, `audience` filter jsonb (plan/status/country/all), `channels` [in-app banner, email, push], `starts_at/ends_at`, `status`) → queued fan-out via existing notification infra; client `GET /announcements/active` for banners.

---

## 13. Cross-cutting concerns

### 13.1 Security
* Tenant isolation (§4.2, §5.6) with automated leakage tests; IDs are ULIDs; 404-not-403 for foreign resources.
* Secrets only in settings (write-only) or `.env`; webhook signatures verified with constant-time compare; gateway payload fields never logged unredacted (card data never touches our servers — hosted gateway pages only; PCI scope = SAQ-A).
* Staff: enforce 2FA for staff roles (existing `security.require_2fa_for_roles`), IP allowlist for admin routes, elevation/impersonation audited, impersonation **read-only by default**, "never_lent" list extended.
* Abuse: reCAPTCHA on register (existing), per-IP/per-user limiters, disposable-email blocking for trial (optional), trial dedupe (§8.3), upload MIME sniffing + size caps + AV hook (optional), CSV-injection-safe exports (prefix `=,+,-,@` cells).
* CORS + Sanctum config for a separately hosted React app: set `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, CORS allowed origins; mobile/other clients use bearer tokens (already supported via `RespondsWithSessionOrToken`).

### 13.2 Privacy, compliance & data lifecycle
* Client data export (self-service + admin), account deletion with grace period (existing), business deletion grace, per-business backup export (**"Backup"** help section): `POST /businesses/{b}/backup` → zip of CSV/JSON + attachments.
* Retention config for revisions, soft-deleted entries, generated reports, webhook payloads.
* Comply with applicable local data-protection law (e.g. Zimbabwe's Cyber and Data Protection Act) and gateway/tax rules — **[VERIFY]** with counsel; record terms/privacy acceptance version (existing `terms_version`).
* Tax: configurable VAT/sales-tax line on invoices; invoice numbering rules per jurisdiction **[VERIFY]**.

### 13.3 Observability
Audit events (`client.*`, `business.*`, `billing.*`, `payment.*`, `gateway.*`, `import.*`, `report.*`, `coach.*`, `admin.*`), Sentry/Flare for exceptions, Pulse custom cards (entries/min, webhook latency, queue wait), correlation id on every request/job/log line.

### 13.4 Health checks to add (spatie/health)
Last successful webhook per gateway (stale > X h while traffic expected), pending payments older than 1 h, failed jobs count, queue latency, `cashbooks:reconcile-balances` last result, trial-reminder command last run (schedule-monitor), gateway API reachability (cheap ping), storage disk usage, Anthropic API reachability (if Coach on).

### 13.5 Scheduler additions (`routes/console.php`, register with schedule-monitor)
`billing:trial-reminders` daily · `billing:expire-trials` hourly · `billing:run-renewals` hourly · `payments:reconcile` every 10 min · `metrics:snapshot` nightly (+ hourly "today") · `cashbooks:reconcile-balances` nightly · `entries:purge-deleted` daily · `reports:purge-expired` daily · `imports:purge-stale` daily · `invitations:expire` daily · `coach:reset-usage` monthly (or derive by month key) · `businesses:purge-deleted` daily (extend `accounts:purge-deactivated`).

---

## 14. Testing strategy (Pest; must pass `composer ci:check`)

### 14.1 Tenant isolation (mandatory, per endpoint group)
Create two businesses with different owners; assert user A **cannot read, list, filter, update, delete, export, import into, or reference by ID** any resource of business B (including inline `contact_id`/`category_id` from another business in an entry payload, attachments, reports, Coach tools). Assert super-admin without impersonation gets 404 on tenant routes. A generic test iterates the route list and fails if a `business_id`-bearing route lacks `business.member`.

### 14.2 Money & billing correctness
* `AmountParser`: table-driven (`100+200*3`, decimals, parentheses, precedence, division rounding, overflow, injection strings).
* Entry totals vs brute-force sum; back-dated edits; soft-delete/restore; book-cache reconcile.
* Payment confirmation **idempotency** (same webhook ×5, concurrent webhook + verify-poll), amount/currency mismatch rejected, forged signature rejected, replay of old event, out-of-order events.
* Subscription state-machine transitions (every edge), trial boundaries in different time zones, proration math, coupon rules, dunning schedule using time travel (`Carbon::setTestNow`).
* Entitlement enforcement at every gated endpoint; expired subscription → read/export OK, writes 402.

### 14.3 Performance & data volume
Seeder `LargeBookSeeder` (1 M entries): list/summary/report within budgets; `EXPLAIN` asserts index usage on key queries.

### 14.4 Contract
OpenAPI updated per endpoint; response-shape tests via existing `ApiDocumentationTest` pattern; gateway adapters tested with recorded fixtures (`Http::fake`) plus a sandbox smoke-test checklist.

---

## 15. Deployment & infrastructure notes
* Postgres 15+ (needs `pg_trgm`), Redis (queue/cache/locks/rate limits), object storage (S3-compatible) for attachments/reports/invoices, process supervisor for **separate queues**: `default`, `webhooks` (high priority), `imports`, `reports`, `coach`, `mail`. Run `php artisan schedule:work`/cron every minute.
* Environment additions: see §17.
* Zero-downtime deploys; migrations backward-compatible (expand → migrate → contract). Nightly DB backups (existing backups module) + restore drill documented.
* Webhook endpoints must be publicly reachable over HTTPS (use a tunnel such as Herd share / ngrok for local sandbox testing).

---

## 16. Phased build plan (backend first)

> **NOTE:** the owner added further functionality after this plan was drafted (accounts, multi-currency, tax, reconciliation, recurring, AI categorisation, forecasting, accounting-firm white-label portals). It is specified in **§21** and the **final, authoritative phase order is §22**, which amends the phases below. Phases 0–5 below remain valid with the amendments listed in §22.

Each phase ends with: migrations + seeders, module registered in `config/modules.php`, permissions seeded, OpenAPI updated, Pest tests green, Pint + Larastan clean, short `docs/phase-N-notes.md` written by the agent. **Phases 6, 7 can run in parallel after 3.**

### Phase 0 — Foundations & decisions
* Add dependencies (§17). Disable `notes`/`todos` by default. Add `users` columns (§4.1) + `account_type` handling + staff middleware alias `staff`. Default-filter `admin/users` to staff.
* Shared building blocks: `Currency`, `Money` helper, `AmountParser`, `CurrentBusiness`, `BelongsToBusiness`, `Idempotency` middleware, `EntitlementExceeded` exception → 402 renderer, named rate limiters, ops-alert helper.
* Env/settings: currency & timezone defaults, `billing.*` settings skeleton.
* **DoD:** `composer ci:check` green; unit tests for money/parser; `account_type` migration back-fills existing users (those holding roles = staff).

### Phase 1 — Tenancy (module `businesses`)
* Tables: businesses, taxonomies + templates, business_members, book_members(stub), business_invitations. Services: `BusinessProvisioner`, `BusinessAccess`, `BusinessOwnershipService`. `business.member` middleware.
* `ProvisionNewClient` on `Registered` (creates business, first book stub, trial placeholder until Phase 3).
* APIs §6.1, §6.3. Profile-strength calc.
* **DoD:** sign-up creates a usable workspace; invite→accept flow; ownership transfer; tenant-isolation suite for this module.

### Phase 2 — Core bookkeeping (module `cashbooks`)
* Books, contacts, categories, payment modes, custom fields, entries, revisions, attachments, aggregates, filter DSL, summary, bulk actions, undo, reconcile command. APIs §6.4–6.5.
* **DoD:** full CRUD with permissions matrix (§5.2); 1 M-entry perf budget met; leakage suite; amount-expression tests.

### Phase 3 — Billing foundation (module `billing`)
* Plans/prices/limits, `EntitlementService`, subscriptions + state machine + events, **trial lifecycle & reminders**, `subscription.writable` + `entitled:` middleware wired into Phases 1–2 endpoints, invoices (no gateway), coupons, comped plans, billing API (§8.4 minus checkout). Seed placeholder plans.
* **DoD:** trial starts at sign-up, expires on schedule, locks writes, never deletes data; entitlement limits enforced; time-travel tests for every transition.

### Phase 4 — Payment gateways (module `gateways`)
* `PaymentGateway` contract, `GatewayManager`, `PaymentConfirmationService`, webhooks inbox, reconcile + dunning jobs, **Manual** gateway first (proves the whole flow without third parties), then **Paystack**, then **Pesepay**, then **ZB** (each only after its **[VERIFY]** items are resolved with sandbox credentials). Invoice PDF + receipts. Maintenance-mode exemption for webhooks.
* **DoD:** end-to-end sandbox payment per gateway activates a subscription; forged/duplicated/out-of-order webhooks harmless; refunds work; gateway health checks live.

### Phase 5 — Admin console (modules `clients`, `billing-admin`, `sales-analytics`, `announcements`)
* §12 APIs, permissions, roles (Finance/Support), `metrics_daily` snapshots, notes/tags, payments console, plans/coupons admin, announcements. Admin Inertia pages are scheduled for the frontend phase.
* **DoD:** an operator can find any client, see trial/plan/payments/usage, extend a trial, comp a plan, approve a manual payment, refund, impersonate read-only, and see revenue/MRR/conversion/churn charts' data — all audited.

### Phase 6 — Reports, exports & imports (modules `reports`, `imports`)
* §9. **DoD:** all five report types as PDF + xlsx, correct totals vs `LedgerSummaryService`; 100 k-row import validated + committed + undone; CSV-injection safe.

### Phase 7 — Coach, content, support (modules `coach`, `content`, `support`)
* §10, §11. **DoD:** Coach answers the five suggestion prompts correctly on seeded data with tool-only data access, quotas enforced, injection test (malicious remark) passes; help/changelog/tickets APIs live.

### Phase 8 — Hardening & frontend hand-off
* Security review (`/security-review`), load test, dependency audit, backup/restore drill, runbooks (webhook outage, stuck payments, balance drift), OpenAPI freeze + generated TS types for the client app, seed/demo data, **API changelog**.
* **DoD:** checklist in §18 complete; hand-off doc lists every endpoint ↔ screen (§19).

---

## 17. Dependencies & configuration to add

**Composer (suggested):** `brick/money` (money), `giggsey/libphonenumber-for-php` (or `propaganistas/laravel-phone`), `openspout/openspout` or `maatwebsite/excel`, `barryvdh/laravel-dompdf` or `spatie/laravel-pdf`, `league/csv`, `anthropic-ai/sdk` (Coach; confirm package name/version at build time), `predis`/phpredis (already configured), optional `spatie/laravel-webhook-client` (only if it fits the signature/idempotency design; the custom inbox in §8.7 is the baseline).
**Postgres:** `CREATE EXTENSION pg_trgm;` (migration).
**`.env` additions:** `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `FILESYSTEM_DISK=s3` (prod), `BILLING_DEFAULT_CURRENCY`, `BILLING_TRIAL_DAYS` (seed value for the setting), `APP_CLIENT_URL` (React app origin, for emailed links/CORS), `APP_ADMIN_URL`. **Gateway credentials and the Anthropic key go in the settings UI (encrypted/secret), not `.env`.**
**Config files to create:** `config/business_permissions.php`, `config/billing.php` (defaults), `config/entitlements.php` (feature/limit key registry), `config/gateways.php` (adapter class map), `config/coach.php`.
**Settings definitions to add (§8.6):** `gateways.*`, `billing.*`, `coach.*`, `reports.retention_days`, `entries.undo_window_minutes`, `signup.require_phone` (optional).

---

## 18. Global Definition of Done (backend complete)
- [ ] Every endpoint in §6, §8.4, §9, §10, §11, §12 implemented, permissioned, rate-limited, audited and in OpenAPI.
- [ ] Tenant-isolation suite green; no route with `business_id` lacks `business.member`.
- [ ] Money/billing/webhook correctness suites green; reconcile & dunning jobs verified with time travel.
- [ ] Trial → pay → renew → fail → recover → cancel flows demonstrated per gateway in sandbox, plus manual payment approval.
- [ ] Admin can manage clients, plans, coupons, payments, refunds, announcements and sees sales/usage metrics.
- [ ] All new modules toggleable; disabled module ⇒ routes 404 and permissions denied (existing `ModulesTest` pattern extended).
- [ ] Health checks, schedule monitors, ops alerts live; runbooks written.
- [ ] `composer ci:check`, Pint and Larastan clean; coverage of critical services > 80 %.

---

## 19. Frontend hand-off map (for the later React phase — not part of backend work)

| Reference screen | Backend module / key endpoints |
|---|---|
| Sign-up / login / welcome | existing auth + `GET /me/context`, onboarding (§6.1–6.2) |
| Business switcher + Add New Business drawer | `GET/POST /businesses`, `/business-taxonomy` |
| Cashbooks list + Add New Book chips | `GET/POST …/books`, `/book-suggestions` |
| Book page: tiles, filters, search, Cash In/Out, entry drawer (contact, category, mode, attachments, custom fields) | `…/entries`, `…/entries/summary`, contacts/categories/payment-modes/custom-fields |
| Add Bulk Entries / Import contacts CSV | `…/imports` |
| Reports (Export Transactions drawer) | `…/reports/preview`, `POST …/reports` |
| Ask Coach (page, chat list, floating button, per-book scope) | `…/coach/*` |
| Business Team (invite, roles & permissions) | `…/members`, `…/invitations`, `…/roles` |
| Business Settings (profile strength, transfer owner, delete) | `PATCH /businesses/{b}`, transfer/delete |
| Subscription & Billing (trial banner, plans, checkout, invoices) | `/billing/*` |
| What's New / Help Docs / Contact Us / Support | `/whats-new`, `/public/help*`, `/support/tickets` |
| **Admin:** dashboard, Clients list/detail, Payments console, Plans/Coupons, Gateways settings, Announcements, Help/Changelog CMS | `/admin/*` (§12) on the existing Inertia admin layout |

---

## 20. Open questions — RESOLVED (see §0.1; kept for history)
1. Final plan names, limits and prices per currency [placeholder catalogue §8.2].
2. Billing owner is the **client user**, trial once per client [per-client subscription].
3. Supported currencies for v1 and which gateway serves which [USD + ZWG via Pesepay/ZB, others via Paystack **[VERIFY]**].
4. Do Paystack's country/currency rules allow the merchant account you hold? Please provide sandbox keys for each gateway and ZB's integration documentation.
5. Employee (data-operator) visibility rules: see totals? edit own entries? time window [own entries only, 24 h, totals hidden by default].
6. Client frontend deployment: same domain as admin (cookie SPA) or separate domain (CORS + bearer) [separate SPA, Sanctum SPA mode on a sibling subdomain].
7. Coach: launch in beta behind a flag, which Claude model/tier, monthly cost cap [flag off, Sonnet-class, quota per plan].
8. Live chat: build ticketing only, or embed a third-party chat widget [tickets + optional widget].
9. Legal: privacy policy/terms text, invoice/tax requirements per country.
10. Product name, domain, branding (must be original — do not reuse the reference product's brand assets or copy).

---

# ADDENDUM — Extended functionality (owner-supplied feature matrix)

Each row of the owner's matrix has a **Core (v1)** column and an **Advanced** column. Core items are scheduled before Advanced ones (§22). Where this addendum contradicts §1–§20, **this addendum wins**.

## 21. Extended functional specification

### 21.1 Money accounts, multi-currency & transfers (module `accounts`)
*Core: multiple cash/bank accounts, opening balances. Advanced: live FX, automated inter-account transfers.*

* **Concept split (important):** a **Book** = a *purpose* grouping (e.g. "December Expenses"); an **Account** = a *container of money* (Cash USD, CBZ Bank ZiG, EcoCash, Petty Cash). Every entry belongs to one book **and** one account.
* **`money_accounts`** — `ulid`, `business_id`, `name`, `kind` (`cash|bank|mobile_money|petty_cash|card|other`), `currency` (ISO-4217, incl. ZWG/ZiG), `opening_balance_minor`, `opening_balance_date`, `institution`, `account_number_masked`, `is_active`, `archived_at`, `sort`. Balance = opening + Σ entries (computed; cached like book aggregates and reconciled nightly).
* `entries` gain: `account_id` (NOT NULL, default = the business's default account, created at provisioning), `fx_rate` (numeric(20,10), nullable when currency = base), `base_amount_minor` (amount in the business base currency, **snapshotted at entry time**), `transfer_id` (nullable), `cleared_at`/`reconciliation_id` (§21.5), `tax_code_id`/`net_amount_minor`/`tax_amount_minor` (§21.3).
* **Transfers** — `transfers` (`ulid`, `business_id`, `from_account_id`, `to_account_id`, `amount_from_minor`, `amount_to_minor`, `fx_rate`, `fee_minor`, `fee_category_id`, `occurred_at`, `note`, `created_by`). Creating one atomically writes a cash-out entry + cash-in entry (+ optional fee entry) linked by `transfer_id`; they are excluded from income/expense totals by a `is_transfer` flag so reports don't double count; editing/deleting a leg edits/deletes the whole transfer. Advanced: **scheduled/automated transfers** (rules: "sweep EcoCash to bank every Friday above X") via §21.4 recurring engine.
* **FX rates** — `fx_rates` (`date`, `base`, `quote`, `rate`, `source` `provider|manual|admin`). `FxService::rate(from,to,date)` with fallback chain: manual business override → admin override → cached provider rate → error. **Live provider [VERIFY]** (e.g. a commercial FX API; Reserve Bank of Zimbabwe interbank vs parallel ZiG rate is a *policy decision* — expose per-business "preferred rate source" setting and always store the applied rate on the entry). Nightly `fx:refresh`; staleness shown in health checks.
* Reports gain **per-account** and **base-currency consolidated** views; unrealised FX gain/loss report (advanced) = revalue foreign-currency account balances at current rate.
* Entitlements: `accounts.max_per_business`, `features.multi_currency`, `features.transfers`, `features.fx_live`.
* API: `/businesses/{b}/accounts` CRUD/archive, `…/accounts/{a}/balance`, `…/transfers` CRUD, `GET /businesses/{b}/fx-rates?from&to&date`, `PUT …/fx-rates/override`. Entry filter DSL gains `accounts: []`.

### 21.2 Transaction entry additions (modules `cashbooks`, `imports`, `inbox`)
* **Recurring transactions (Core)** — see §21.4.
* **CSV/Excel statement upload (Core)** — uploads a *bank statement* into `bank_statements`/`statement_lines` (§21.5) **or** bulk-creates entries via §9.2; same mapper UI/pipeline, different target. Parsers per known bank layout are pluggable (`StatementParser` interface; generic CSV mapper first; PDF statement OCR later **[advanced]**).
* **Receipt attachment (Core)** — already §5.4; add optional **OCR/AI extraction** (§21.6) from an attached receipt image → suggested amount/date/vendor/tax.
* **Direct bank feeds / Open Banking (Advanced)** — `bank_connections` (`business_id`, `money_account_id`, `provider`, `consent_ref` encrypted, `status`, `last_synced_at`, `expires_at`) behind a `BankFeedProvider` interface that pushes lines into `statement_lines` (never straight into entries). **[VERIFY]** which aggregators operate in Zimbabwe/target countries (coverage is thin; many markets only offer file export or bank-specific APIs) — design the interface now, implement providers only when a real one is contracted.
* **WhatsApp / email receipt forwarding (Advanced)** — **`inbox_items`** (`ulid`, `business_id`, `channel` `email|whatsapp|upload`, `sender`, `raw_ref`, `attachments`, `status` `new|extracted|needs_review|accepted|rejected`, `extracted` jsonb, `entry_id`).
  * Email: each business gets a unique inbound address (`<token>@in.<domain>`); inbound-parse webhook from the mail provider (Postmark/Mailgun/SES **[VERIFY]**) → `POST /api/v1/webhooks/inbound-email` (signature-verified, in the maintenance exemption list).
  * WhatsApp: WhatsApp Business Cloud API webhook (Meta verification handshake + `X-Hub-Signature-256`), sender phone must match a verified team member, else ignored/queued for approval **[VERIFY]** Meta business verification & template rules.
  * Pipeline: store attachment (Media) → extraction job (§21.6) → **draft entry for human review** (`needs_review`); nothing posts to the ledger without acceptance unless the business enables auto-accept above a confidence threshold. Sender allow-list + per-plan monthly quota; attachments virus/MIME-checked.
  * API: `GET /businesses/{b}/inbox`, `POST …/inbox/{i}/accept|reject`, `PATCH …/inbox/{i}`.

### 21.3 Chart of accounts, tax/VAT & bulk-edit rules (module `cashbooks`)
* **Custom chart of accounts** — `categories` are extended into a lightweight chart: add `code` (nullable, unique per business when set), `parent_id` (tree, max depth 3), `class` (`income|expense|asset|liability|equity|transfer|other`), `default_tax_code_id`, `export_code` (for accountants' software). Seed per business-category templates; import/export chart as CSV. Existing flat categories remain valid (class defaults to income/expense from `kind`).
* **Tax codes** — `tax_codes` (`ulid`, `business_id`, `name`, `code`, `rate_bps` (e.g. 1500 = 15%), `kind` `output|input|exempt|zero_rated`, `inclusive_default` bool, `is_active`; country presets seeded **[VERIFY rates with a local tax adviser — do not hard-code legal rates]**). On entry: choose tax code and whether the typed amount is tax-inclusive; server stores `net_amount_minor`, `tax_amount_minor`, `amount_minor` (gross) with integer rounding rules documented and tested.
* **VAT/tax report** — per period: output tax (sales), input tax (purchases), net payable, grouped by tax code and by category; drill-down to entries; export PDF/CSV in a layout configurable per country (`TaxReportFormatter` interface).
* **Bulk edit & rules engine** — `entry_rules` (`ulid`, `business_id`, `name`, `priority`, `conditions` jsonb (remark contains/regex-free `starts_with|contains`, contact is, amount between, account is, type is), `actions` jsonb (set category / contact / payment mode / tax code / add tag), `apply_on` (`create|import|inbox|manual_run`), `is_active`, `stats`). `RuleEngine::apply(EntryDraft)` runs first-match or all-match by setting; **"Apply to existing"** runs queued with preview count and undo (batch id). Bulk edit endpoint from §6.5 is extended with `set_tax_code`, `add_tag`. Entitlement `features.rules` / `rules.max`.
* Entry **tags** (`tags`, `entry_tag`) for free-form grouping (also usable in filters/reports).

### 21.4 Recurring transactions & scheduled transfers (module `recurring`)
* **`recurring_rules`** — `ulid`, `business_id`, `book_id`, `account_id`, template fields (type, amount_minor, category, contact, payment mode, remarks, tax code, custom), `kind` (`entry|transfer`), `frequency` (`daily|weekly|monthly|yearly|custom_cron_like`), `interval`, `by_weekday|by_monthday`, `starts_on`, `ends_on|max_occurrences`, `next_run_at`, `timezone`, `status` (`active|paused|ended`), `auto_post` bool (false = create **draft/reminder** requiring approval), `last_run_at`, `created_by`.
* Scheduler `recurring:run` (every 5 min) with row-locking (`SELECT … FOR UPDATE SKIP LOCKED`), **idempotent per (rule, occurrence_date)** via unique index on `recurring_occurrences(rule_id, occurrence_date)`; catch-up policy for missed runs (`skip|post_all|post_latest`); month-end handling (31st → last day).
* Occurrences appear as normal entries with `source='recurring'` and `recurring_rule_id`; skip/edit single occurrence supported; reminders via notifications.
* The same table drives the **forecast** (§21.7).
* API: `/businesses/{b}/recurring` CRUD, `POST …/{r}/pause|resume|run-now`, `GET …/{r}/occurrences`, `GET …/recurring/upcoming?days=`. Entitlement `features.recurring`, `recurring.max`.

### 21.5 Reconciliation (module `reconciliation`)
*Core: side-by-side statement vs cashbook, cleared/uncleared, variance check. Advanced: AI auto-matching.*

* **`bank_statements`** — `ulid`, `business_id`, `money_account_id`, `period_start/end`, `opening_balance_minor`, `closing_balance_minor`, `source` (`upload|feed|manual`), `file_attachment_id`, `status`, `imported_by`.
* **`statement_lines`** — `ulid`, `statement_id`, `posted_on`, `description`, `reference`, `amount_minor` (signed; credit +, debit −), `balance_after_minor` (if provided), `fingerprint` (hash of date+amount+description+running balance, `UNIQUE(account, fingerprint)` to prevent double-import), `match_status` (`unmatched|suggested|matched|ignored|created_entry`).
* **`reconciliations`** — `ulid`, `business_id`, `money_account_id`, `statement_id`, `status` (`draft|in_progress|completed|reopened`), `statement_closing_minor`, `cleared_balance_minor`, `variance_minor`, `completed_by/at`.
* **`reconciliation_matches`** — many-to-many allocation: `statement_line_id`, `entry_id`, `allocated_minor`, `method` (`exact|rule|fuzzy|ai|manual`), `confidence` (0–1), `status` (`suggested|confirmed|rejected`). Supports **1 line ↔ N entries (batch deposits)**, **N lines ↔ 1 entry (partial payments)** and **line ↔ entry + fee entry** (bank charges).
* Entries get `cleared_at` and `reconciliation_id`; **status**: `uncleared` → `cleared` (matched) → `reconciled` (reconciliation completed). Reconciled entries are **locked** (edit/delete requires reopening the reconciliation; audited; period lock setting `books.locked_until`).
* **Variance check:** `variance = statement_closing − (account_opening + Σ cleared entries)`; completing requires `variance = 0` or an explicit "adjustment entry" (offered with one click: creates a categorised adjustment entry for the difference, e.g. bank fees/interest).
* **Matching engine (`MatchEngine`, pipeline in order, each stage only sees what the previous left unmatched):**
  1. *Exact:* same signed amount, date within ±N days (setting), same account, reference/remark token match.
  2. *Rule-based:* tenant rules (§21.3) such as "BANK FEE" lines → create fee entry suggestion.
  3. *Fuzzy:* trigram/Levenshtein on description vs remark/contact, amount tolerance, date proximity; scoring function documented and unit-tested.
  4. *Combinatorial:* batch deposits / partial payments via bounded subset-sum (cap candidate set size & runtime) — deterministic, no LLM.
  5. **AI assist (advanced):** only for leftovers; LLM sees *minimal* anonymised line + candidate list and returns ranked IDs + rationale (§21.6). Suggestions are never auto-confirmed below a configurable confidence; always user-confirmable; every accept/reject is stored as feedback.
* API: statements upload/list/map (reuse §9.2 wizard), `GET …/reconciliations/{r}` (**side-by-side payload**: statement lines vs unreconciled entries, with suggested pairings), `POST …/{r}/auto-match`, `POST …/{r}/matches` (manual), `DELETE …/matches/{m}`, `POST …/{r}/create-entry-from-line`, `POST …/{r}/complete|reopen`, `GET …/{r}/variance`. Entitlement `features.reconciliation`, `features.ai_matching`.

### 21.6 AI assistance (module `ai-assist`; shares provider code with `coach`)
* **Auto-categorisation & tax coding:** `CategorySuggester` returns `{category_id, tax_code_id, contact_id?, confidence, reason, source}`. Order of precedence: **rules → contact history (most frequent category for that contact/remark pattern) → LLM** for messy descriptions. Applies to manual entry (suggestion chips), imports, statement lines, inbox items. Stored in `entry_suggestions` (`entry_id|line_id|inbox_id`, suggestion jsonb, `confidence`, `status` `pending|accepted|rejected|edited`) — acceptance rate is a tracked metric and fine-tunes thresholds; accepted edits can auto-propose a **new rule**.
* **Receipt/document extraction:** image/PDF → structured JSON (date, total, tax, vendor, currency, line items) using a vision-capable Claude model; validated against a JSON schema; always lands as a **draft** (§21.2).
* **Safety/cost rules (same as §10):** model only receives the minimum text/image required, tenant data never mixed across calls; outputs are schema-validated suggestions, never writes; per-plan quotas (`ai.suggestions_per_month`, `ai.extractions_per_month`), caching of identical descriptions (hash → suggestion) to cut cost, circuit-breaker + graceful degrade to rules/history when the API is down, all calls metered in `ai_usage` (shown in admin), model id read from settings (use the current model id from the `claude-api` skill at build time).
* Endpoints: `POST /businesses/{b}/ai/suggest-category` (batch up to N descriptions), `POST …/ai/extract-receipt`, feedback `POST …/ai/suggestions/{s}/feedback`.

### 21.7 Reporting, forecasting, anomaly alerts & immutable audit (modules `reports`, `insights`)
* **New reports (Core):** *Cash-flow summary* (opening → inflows by class → outflows by class → closing, per period, per account/consolidated), *Category breakdown* (already §9.1, now tree-aware roll-ups), *VAT/tax report* (§21.3), *Reconciliation report* (per completed reconciliation), *Account statement* (per money account with running balance), *Receivables/Payables by contact*. Formats PDF/xlsx/CSV.
* **Immutable audit log (Core):** `entry_revisions` (§5.4) becomes **tamper-evident**: each row stores `prev_hash` and `hash = SHA-256(prev_hash ‖ canonical_json(row))` per business chain; DB role for the app has **no UPDATE/DELETE** on the table (enforced by migration grants/trigger raising an exception); `GET /businesses/{b}/audit/verify` recomputes the chain and reports the first break; nightly verification job alerts ops on mismatch. Also covers reconciliation completion/reopen, rule changes, account/currency changes, period locks, role changes, exports. Business-visible audit trail (admin role) with filters; platform `audit_logs` remains for operator actions. Retention ≥ the legal minimum **[VERIFY]**; soft-deleted entries keep revisions.
* **Cash-flow forecasting (Advanced):** `ForecastService` — deterministic baseline first: opening balance + **scheduled items** (recurring rules §21.4, unpaid invoices/receivable & payable contacts with due dates if invoicing exists) + **statistical projection** of the unscheduled remainder (seasonal moving average / ETS per category over trailing 6–12 months, with min-history guard) → 30/60/90-day projected balance per account, best/worst band, **runway** and "projected negative balance on <date>" warnings. LLM only *explains* results in Coach; it never produces the numbers. Table `forecast_snapshots` for trending accuracy. Endpoint `GET /businesses/{b}/insights/forecast?days=90&account=`.
* **Anomaly alerts (Advanced):** `AnomalyDetector` jobs (nightly + on entry create for cheap checks) → `alerts` (`ulid`, `business_id`, `type`, `severity`, `entry_ids`, `evidence` jsonb, `status` `open|dismissed|resolved`, `dismissed_by`). Detectors: **duplicate entries/bills** (same amount+contact within window, or fuzzy remark), **unusual spend** (category/contact amount > z-score or IQR threshold vs trailing history), **round-number/just-below-limit** patterns, **after-hours or weekend bulk entries by an employee**, **large cash-out vs balance**, **negative account balance**, **FX rate outlier**, **missing recurring entry**. Dismissals teach per-business thresholds. Notifications per preference; `GET/PATCH /businesses/{b}/insights/alerts`.
* Entitlements: `features.forecast`, `features.anomaly_alerts`, `features.advanced_reports`.

### 21.8 SaaS monetisation — tiers, usage limits & accounting-firm white-label (modules `billing`, `firms`)
* **Tiers by user/account count (Core):** extend the §8.2 catalogue with `members.max_per_business`, `accounts.max_per_business`, `businesses.max`, plus **metered usage** (`usage_counters`: `owner`, `metric`, `period`, `value`) for entries/month, AI suggestions, extractions, OCR pages, inbound-receipt messages, storage, report exports. `EntitlementService::consume(metric, n)` is atomic (Redis + DB) and returns remaining quota; soft warning at 80 %, hard block (402) at 100 %, optional **overage packs / top-ups** (`addons` purchasable via the same checkout) **[DECISION]**. Usage visible to the client (`GET /billing/usage`) and in the admin client view.
* **Accounting-firm / white-label portal (Advanced) — new tenant type `Firm`:**
  * **`firms`** — `ulid`, `owner_id`, `name`, `slug` (subdomain `<slug>.<domain>`), `custom_domain` (+ verification token, TLS handled at the edge/proxy **[VERIFY hosting]**), `branding` jsonb (logo, favicon, colours, email sender name/footer, login-page copy), `status`. **`firm_members`** (`firm_id`, `user_id`, `role` `owner|manager|accountant|bookkeeper`, `status`). **`firm_clients`** (`firm_id`, `business_id`, `status` `invited|active|revoked`, `granted_role` (business role the firm's staff receive — new tenant role **`accountant`**: read all, reconcile, categorise, create entries, run reports; no billing/ownership/delete), `granted_by`, `accepted_at`, `permissions` jsonb overrides). Linking requires the **business's Primary Admin to accept** an invitation (and may revoke at any time); every cross-tenant access by firm staff is audit-logged on the *business* audit chain.
  * **Multi-client workspace APIs** (`/api/v1/firms/{firm}/…`): client list with health summary (cash position, uncategorised count, unreconciled count, open alerts, trial/plan status), cross-client dashboards, bulk actions (apply rule/chart-of-accounts template to many clients), task/queue view ("needs attention"), invite/onboard a new SME (creates the business under the client's ownership with the firm attached).
  * **Authorization:** `BusinessAccess` (§5.2) resolves the effective role as `max(direct membership, firm grant)`; `business.member` middleware accepts either; firm-granted access appears in `GET /me/context` separately. Never expose a firm's other clients to a firm user.
  * **White-label portal for SME clients:** requests arriving on `<slug>.<domain>`/custom domain resolve a **`TenantBrand`** (public endpoint `GET /public/brand` returns logo/colours/copy/legal text) so the same React app renders firm-branded login, emails (`MailBrandResolver` swaps sender name/logo/footer; reuse the template's branded email layer), invoice/report PDFs ("Prepared by <Firm>") and notifications. Platform branding remains for non-firm users. Sign-ups on a firm domain are auto-linked to that firm (pending Primary Admin consent already implied by sign-up on the firm's invite link).
  * **Billing for firms:** subscriptions become polymorphic — `subscriptions.billable_type/billable_id` (`user|firm`) replaces `user_id` from §8.3 (same for `invoices`, `payments`, `payment_methods`, `usage_counters`; `EntitlementService::for(Billable)`). Firm plans are priced **per active managed client business (tiered/graduated) + seats**, with a client-count `entitlement` (`firm.clients.max`), optional "client pays own plan" vs "firm pays for all" mode (`firm_clients.billing_mode`). Businesses managed under a "firm pays" arrangement inherit the firm's entitlements.
  * **Admin console additions:** `Firms` list/detail (members, clients, branding, domain status, plan, usage), approve/suspend firm, domain verification status, impersonate firm owner (read-only), firm-level analytics (clients managed, MRR from firms). Permissions: `firms.view`, `firms.manage`, `firms.billing_override`.
* Entitlements to add: `firms.enabled`, `firm.clients.max`, `firm.members.max`, `features.white_label`, `features.custom_domain`.

### 21.9 Schema/behaviour amendments to earlier sections (summary for the agent)
| Earlier section | Amendment |
|---|---|
| §4.1 | `account_type` gains no new value; firm staff are `customer` users with `firm_members` rows. |
| §5.2 matrix | Add role **`accountant`** (firm-granted or direct): reports ✔, reconcile ✔, categorise ✔, add/edit entries ✔, rules/chart ✔, team ✖, billing ✖, delete business ✖, transfer ✖. |
| §5.4 `entries` | Add `account_id`, `fx_rate`, `base_amount_minor`, `transfer_id`, `is_transfer`, `tax_code_id`, `net_amount_minor`, `tax_amount_minor`, `cleared_at`, `reconciliation_id`, `recurring_rule_id`, `inbox_item_id`; `source` gains `recurring|inbox|statement|transfer|ai`. Locked when `reconciled` or `entry_at <= books.locked_until`. |
| §5.4 `entry_revisions` | Hash-chained, append-only (§21.7). |
| §7.3 filter DSL | Add `accounts`, `tags`, `tax_codes`, `status` (`uncleared|cleared|reconciled`), `source`. |
| §8.3 / §8.8 | `user_id` → `billable_type/billable_id` (user or firm). |
| §12 admin | Add Firms, AI/usage cost dashboards, FX-rate admin, inbound-channel health (email/WhatsApp), anomaly-alert volume. |
| §13.5 scheduler | Add `recurring:run` (5 min), `fx:refresh` (daily), `audit:verify-chain` (nightly), `insights:anomalies` (nightly), `insights:forecast` (nightly), `inbox:poll-stuck` (15 min), `firms:verify-domains` (hourly), `usage:rollup` (daily). |
| §13.1 security | Inbound webhooks (email/WhatsApp/bank-feed) signature-verified; firm cross-tenant access audited on the client's chain; AI input minimisation; DB-level append-only for revisions. |
| §14 tests | Add: transfer atomicity & no double counting; FX snapshot immutability; tax rounding table; recurring idempotency & month-end; reconciliation variance math and locking; matcher precision/recall on a labelled fixture set (target ≥ 95 % precision on exact+fuzzy stages); hash-chain tamper detection; forecast determinism; anomaly detectors on fixtures; **firm access isolation (firm A cannot see firm B's or non-linked businesses)**; white-label brand resolution and email branding. |

## 22. FINAL phase order (authoritative — supersedes §16 ordering)

| # | Phase | Modules / contents | Notes |
|---|---|---|---|
| 0 | Foundations | §16 Phase 0 + `FxService` skeleton, hash-chain helper, `BillableContract` (so billing is polymorphic from day one) | Do the polymorphic billable now — retrofitting is expensive. |
| 1 | Tenancy | `businesses` (+ `accountant` role, firm-ready `BusinessAccess`) | |
| 2 | Core bookkeeping | `cashbooks` **+ `accounts` (money accounts, opening balances, transfers, base/account currency snapshot), chart of accounts, tax codes, tags, hash-chained revisions** | Entries must be born with `account_id`/tax columns — avoid later rewrites. |
| 3 | Billing foundation | `billing` (polymorphic billable, tiers by users/accounts, usage counters, trial, invoices) | |
| 4 | Payment gateways | `gateways` (Manual → Paystack → Pesepay → ZB) | |
| 5 | Admin console | `clients`, `billing-admin`, `sales-analytics`, `announcements` | Firms screens added in Phase 11. |
| 6 | Reports, import & rules | `reports` (incl. cash-flow, VAT, account statement), `imports`, **`entry_rules` engine, bulk edit** | |
| 7 | Recurring & reconciliation (Core) | `recurring`, `reconciliation` (statement upload, manual + exact/rule/fuzzy/combinatorial matching, cleared/reconciled, variance, locking) | Deterministic only — no AI yet. |
| 8 | Coach, content, support | `coach`, `content`, `support` | |
| 9 | AI assist | `ai-assist`: category/tax suggestion, receipt extraction, AI match assist; usage metering & quotas | Needs Phases 6–7 data + feedback loop. |
| 10 | Insights | `insights`: forecasting, anomaly alerts; live FX refresh & scheduled transfers | |
| 11 | Firms / white-label | `firms`: firm entity, client linking & consent, multi-client APIs, brand resolver, branded email/PDF, firm billing, admin firm screens | |
| 12 | Inbound channels & bank feeds | `inbox` (email + WhatsApp receipt forwarding), `BankFeedProvider` + first real provider if one is contracted | Provider-dependent **[VERIFY]**; can slip without blocking release. |
| 13 | Hardening & hand-off | security review, load/perf (1 M entries; 100 k statement lines reconcile < 30 s), backup/restore drill, OpenAPI freeze, runbooks | |

**Release gating suggestion:** *MVP* = Phases 0–5 + Phase 6 (basic reports/import) → *v1.0* adds 7, 8 → *v1.1* adds 9, 10 → *v1.2* adds 11 → *v1.3* adds 12. Every phase keeps the §16 Definition-of-Done checklist plus its own tests from §21.9.

### 22.1 Added open questions — RESOLVED (see §0.1; kept for history)
11. ZiG/USD rate policy: official interbank vs parallel vs user-entered [per-business setting, default = manual entry with admin-published daily reference rate].
12. Are accounting firms a launch segment or later? [later — Phase 11, but billable polymorphism is built in Phase 0].
13. Firm pricing: per managed client, per seat, or flat tiers [graduated per active client + seats].
14. Tax regimes to support first (Zimbabwe VAT, SA VAT, Nigeria VAT…) and who maintains the presets [owner supplies; stored as data, not code].
15. Bank-feed targets: which banks/aggregators are realistic [none at launch; statement upload only].
16. WhatsApp number ownership/verification (Meta Business) and inbound email provider [decide before Phase 12].
17. Audit retention period and whether hash-chain verification must be exposed to external auditors [retain indefinitely; verification endpoint for admins].

---

# ADDENDUM 2 — Reuse the billing & gateway code already built in `../aichatbot`

**Source project:** `C:\Users\eugem\Herd\aichatbot` (same Laravel/Inertia template, same module system, same Postgres). I read its billing code in full: `app/Services/Billing/*`, `app/Http/Controllers/Api/V1/Billing/*`, `app/Modules/Billing`, `routes/billing.php`, `routes/billing-public.php`, `routes/admin-panel.php`, the billing migrations, `app/Console/Commands/{RenewExpiringAccounts,DowngradeLapsedAccounts,ExpireStalePendingInvoices,SendBillingReminders,ApplyScheduledDowngrades}.php`, `app/Models/{Account,Plan,Invoice,TrialRecord}.php`, `app/Concerns/BelongsToAccount.php`. **Do not re-read my earlier §8 design as a spec; use the real code as the spec.** Everything below is what that code actually does, followed by exactly what to change when porting it into this project.

## 23. What aichatbot already implements (verified in code)

### 23.1 Tenancy & account model (the pattern to copy)
* **`Account` = the tenant *and* the billing entity.** Columns: `ulid`, `name`, `billing_country` (default `ZW`), `plan_id`, `paid_until` (date), `trial_ends_at` (date), `pending_plan_id` + `pending_plan_from` (scheduled downgrade), `extra_messages` (top-up balance), `suspended_at`. Every client user has `users.account_id`; **staff users have `account_id = NULL`**.
* **No `subscriptions` table.** Subscription state is derived from the account: `Account::isCurrent()` (free plan → not trial-ended; paid plan → `paid_until >= today`), `isOnFreeTrial()`, `freeTrialEnded()`, `freeTrialDaysLeft()`, `isInGracePeriod($days)`. Dates are compared as **calendar days** (the last day counts fully).
* **`BelongsToAccount` trait** (global scope `where account_id = auth user's account_id`; auto-fills `account_id` on create; `scopeWithoutAccountScope()`). Documented caveat: guests, queued jobs, console commands and **staff** get **no** scope — code on those paths must scope explicitly. Webhook controllers therefore use `Invoice::withoutAccountScope()`.
* **`EnsureUserBelongsToAccount` middleware** on every client route group: staff (no account) get a clear 403 instead of a 500, because super-admin bypasses `can:` gates.
* **Account is created in `AuthService::register(..., $createAccount = true)` → `createAccountFor($user)`** (admin-created users pass `createAccount: false`), which also calls `TrialService::startFor($account)`. Then `event(new Registered($user))`.

### 23.2 Plans
`plans`: `ulid`, `name`, `price_usd` decimal(8,2) (**prices are stored in USD only**), `trial_months` (a $0 plan with `trial_months > 0` is a "free month" plan), `message_quota`, `model_tier`, `max_reply_tokens`, `features` json. `Plan::allows($feature, $defaultWhenPaid)` reads `features`; **Laravel Pennant** (`Feature::for($account)`) caches per-account feature flags, and billing code calls `Feature::for($account)->forget([...])` whenever the plan changes. Billing is **monthly only** (`paid_until = base + 1 month`, no yearly interval, no coupons, no tax).

### 23.3 Invoices & the one gateway interface
* **`invoices`**: `ulid`, `account_id`, `plan_id`, `kind` (`plan` | `topup`), `message_count` (top-ups), `amount` decimal, `currency`, `usd_amount`, `exchange_rate` (records the USD price and rate behind a non-USD invoice), `gateway` (enum `InvoiceGateway`: `paynow|pesepay|zb|paystack|stripe`), `gateway_reference`, `poll_url` (text), `status` (`pending|paid|failed|expired`), `paid_until`. Indexes `(account_id,status)`, `(status,created_at)`.
* **Interface** `ZimPaymentGateway`: `charge(Invoice): ChargeResult(success, redirectUrl, pollUrl, reference)` and `pollStatus(Invoice): PollResult(paid, message, amount, raw)`. Gateways **never touch the database**; `BillingService` owns every state change. `PaymentGatewayException` (renders as a plain 422).
* **`GatewayResolver`**: `primary()` from setting `billing.primary_gateway` (default pesepay); `make($gateway)` builds the adapter from `config('services.*')`; `for($invoice->gateway)` returns the adapter **the invoice was created with**, so changing the primary never leaves a pending invoice polled through the wrong provider.
* **`BillingService`** (the heart — port as-is):
  * `createInvoice(account, plan, ?gateway, currency)` — reuses an existing pending invoice for the same plan (double-click safe), then `initiateCheckout()`.
  * `createTopUpInvoice(...)` — priced at the plan's own per-message rate (`messageRateUsd`, min $1, 100–100 000 messages); extra messages are credited to `accounts.extra_messages`.
  * `switchGateway(invoice, gateway, currency)` — before moving a pending invoice it **asks the old gateway first** (customer may already have paid), then clears references and re-prices.
  * `initiateCheckout(invoice)` — calls `charge()`; on `PaymentGatewayException` marks the invoice `failed`; stores `gateway_reference` + `poll_url`; sets a transient `redirect_url` read once by `InvoiceResource`.
  * **`confirmPayment(invoice)`** — **idempotent**, callable from webhook, from the authenticated status-poll endpoint, and from a sweep, in any order. It **never trusts a webhook body**: it calls `pollStatus()`, rejects an amount mismatch (`abs(diff) > 0.009`, logged), then inside `DB::transaction` re-loads the invoice `lockForUpdate()` and re-checks `status === pending`. A plan payment extends from `max(paid_until, now)` by one month (`addMonthNoOverflow`), clears `trial_ends_at`, sets the plan (unless it is paying for the already-scheduled lower plan, in which case it only renews it), clears the pending downgrade, and forgets Pennant caches.
* **Security rules baked into every adapter:** per-attempt unique reference (`<invoice ulid>-<random6>`), `poll_url` checked against an **allow-listed base URL prefix** before it is ever requested ("only ever ask the gateway, whatever is stored on the row"), reply must be about *our* reference and currency, HTTP errors/timeouts are caught and returned as "not paid" (never throw out of `pollStatus`), vendor exceptions are wrapped into `PaymentGatewayException`.

### 23.4 The four gateways (concrete, working facts)
| Gateway | Class | How it works | Currency |
|---|---|---|---|
| **Pesepay** | `PesepayGateway` | Uses the official SDK **`codevirtus/pesepay ^1.0`** (`createTransaction`, `initiateTransaction`, `pollTransaction`); `returnUrl` = `billing.invoices.complete`, `resultUrl` = `api.v1.billing.webhooks.pesepay` (carries only *our* invoice ulid). Creds: `integration_key`, `encryption_key`, `sandbox` flag. SDK sometimes throws raw exceptions → every call wrapped. No explicit "failed" signal → unpaid stays `pending` until the stale sweep expires it. | USD |
| **ZB (Smile&Pay)** | `ZbGateway` | Hosted **Standard Checkout**. Sandbox `https://zbnet.zb.co.zw/wallet_sandbox_api/payments-gateway`, live `https://zbnet.zb.co.zw/wallet_gateway/payments-gateway`; headers `x-api-key` / `x-api-secret`; `POST /payments/initiate-transaction` (`orderReference`, `amount`, `currencyCode` numeric **USD 840 / ZWG 924**, `itemName`, `itemDescription`, `returnUrl`, `resultUrl`) → success when `responseCode === '00'` and `paymentUrl` is https; `GET /payments/transaction/{orderReference}/status/check`; paid when status ∈ {PAID, SUCCESS, SUCCESSFUL, COMPLETED}. ZB's customer page offers EcoCash, InnBucks, Omari, OneMoney, eWallet and cards. **ZB rejects a repeated `orderReference`** ("Duplicate Order", code 06) → per-attempt suffix is mandatory. Result callback is **unsigned** → body ignored. | USD (ZWG code mapped, not yet offered) |
| **Paystack** | `PaystackGateway` | `POST https://api.paystack.co/transaction/initialize` (amount in subunits as string, `callback_url`, metadata); verify via `GET /transaction/verify/{reference}`; paid only if `status=success` **and** `reference` matches **and** currency matches. **One webhook URL per account**, `x-paystack-signature` = HMAC-SHA512(raw body, secret) checked with `hash_equals`; signed event is only used to *find* the invoice (ulid = prefix of reference); always 200 for a valid signature (Paystack retries 72 h). Needs the payer's email. | **ZAR only** (matches the Paystack-merchant constraint flagged earlier) |
| **Paynow** | `PaynowGateway` | Fourth gateway (Zimbabwe, hash-signed status posts; body still not trusted, re-polled). | USD |
Webhook routes (`routes/billing-public.php`, module `billing`, limiter `billing-webhook`): `POST api/v1/billing/webhooks/{pesepay|paynow|zb}/{invoice}` (plain route param, **not** `{invoice:ulid}` binding — middleware-priority reason documented in the file) and `POST api/v1/billing/webhooks/paystack`. Public plans: `GET api/v1/billing/public/plans`.

### 23.5 Gateway catalog, currencies, admin
* **`PaymentGatewayCatalog`**: per-gateway admin-editable **enabled / display name / description / logo** stored as JSON in settings key `billing.gateway.<id>`; **API keys stay in `.env` → `config/services.php`** and are never stored or sent to a browser — the admin page only reports `configured` + which env vars are missing and refuses to enable an unconfigured gateway. Offering rules: enabled **and** configured **and** supports the currency; default gateway first; if everything is switched off the primary is still offered so nobody is stranded. `makeDefault()` (setting `billing.primary_gateway`). Paystack's webhook URL is shown in the admin UI.
* **`BillingCurrencies`**: plan prices in USD; **ZAR** offered only when switched on, a staff-set **rate (R per $1)** exists, and Paystack is ready; round-up-to-whole-rand option; invoice stores `usd_amount` + `exchange_rate`.
* **Admin API** (`routes/admin-panel.php`, `Api\V1\Admin\Gateways\*`): list/update gateway, upload/delete logo, show/update currencies (same permission as editing plans).
* **Customer API** (`routes/billing.php`, `auth:sanctum` + `EnsureUserBelongsToAccount`): `GET billing/plans`, `account`, `gateways`, `invoices`, `invoices/{ulid}`, `invoices/{ulid}/status`; `POST invoices`, `POST top-ups`, `POST invoices/{ulid}/checkout` (re-initiate / switch gateway / currency), `POST|DELETE downgrade`. Permissions `billing.invoices.view`, `billing.plan.manage`. Web pages `billing`, `billing/invoices/{ulid}`, `billing/invoices/{ulid}/return` (named `.complete`, not `.return`, because Wayfinder generates a JS identifier from the route name).

### 23.6 Lifecycle jobs (scheduled in `routes/console.php`)
| Command | When | Behaviour |
|---|---|---|
| `billing:expire-stale-invoices` | daily | `pending` older than 7 days → `expired` (the only terminal path for abandoned Pesepay/ZB invoices). Runs **before** renewals so it doesn't block a fresh invoice. |
| `billing:renew-expiring-accounts` | daily | Paid accounts with `paid_until <= now+3 days` (or null) and no pending plan invoice → `createInvoice()` for `pendingPlan ?? plan` (skips a move to a free plan) + `RenewalInvoiceCreated` notification. **Renewal = invoice + emailed pay link; no auto-debit** (documented: Zimbabwean mobile money has no recurring charges). |
| `billing:send-reminders` | daily 08:00 | `Reminders::run()` via `ReminderSender::once(account, kind, date, …)` (idempotent per account+kind+date): renewal heads-up 4–7 days out, overdue-in-grace, free-month at 7/3/1 days left and the day after it ends; low-balance top-up reminders. |
| `billing:apply-scheduled-downgrades` | daily | `PlanChangeService::applyScheduled()` when `pending_plan_from` has passed. |
| `billing:downgrade-lapsed-accounts` | daily | paid plan whose `paid_until` is older than `LapsePolicy::graceDays()` (setting `billing.lapse_grace_days`, default 7, clamped 0–90) → free plan + `PlanDowngraded` notification; `--dry-run`. Nothing is deleted. |
`PlanChangeService`: choosing a cheaper plan **charges nothing** and is scheduled for the end of the paid period (cancellable); on a lapsed/free account it is immediate; pending invoices are expired when intent changes; paying for the scheduled plan renews it without changing today's plan; any other payment is a deliberate change and clears the schedule.

### 23.7 Trial anti-abuse
`TrialService::startFor($account)` sets `trial_ends_at = today + trial_months` if the plan offers a trial. **`trial_records`** (kept when an account is deleted — `nullOnDelete`) records each website that used a trial (`granted_site` UNIQUE), with `blocked`/`flagged` statuses; a second account using the same website has its free month ended immediately but can still pay. `siteFor()` normalises `www.`/subdomains and knows two-part TLDs (`co.zw`, `co.za`).

## 23.8 Port plan — what to copy, what to change, what is still missing

**A. Copy (near verbatim, rename namespaces only):**
`app/Services/Billing/{BillingService,GatewayResolver,PaymentGatewayCatalog,ZimPaymentGateway,ChargeResult,PollResult,PaystackGateway,PesepayGateway,ZbGateway,PaynowGateway,PlanChangeService,LapsePolicy,TrialService,Reminders,ReminderSender,UsageAlerts}.php`, `App\Exceptions\PaymentGatewayException`, `App\InvoiceGateway`, `App\InvoiceStatus`, `App\Models\{Account,Plan,Invoice,TrialRecord,BillingReminder}` (+ factories), `App\Concerns\BelongsToAccount`, `EnsureUserBelongsToAccount`, `app/Modules/Billing/BillingServiceProvider.php` (incl. the `billing-webhook` and `billing-public-plans` rate limiters), billing controllers/requests/resources/notifications, the five `billing:*` commands + schedule lines, admin `Gateways/*` controllers + `routes/admin-panel.php` gateway block, billing migrations (`plans`, `accounts`, `add_account_id_to_users`, `invoices`, `add_paid_until`, `usage_counters`, `add_billing_permissions`, `add_free_trials`, `add_scheduled_downgrade`, `add_rate_columns_to_invoices`, `add_message_top_ups_and_reminders`) — **squash into new, correctly ordered migrations** for this project (don't copy timestamps that collide with the template's), `composer require codevirtus/pesepay`, the `config/services.php` blocks for `pesepay`, `paynow`, `zb`, `paystack` and the `.env.example` keys (`PESEPAY_INTEGRATION_KEY/ENCRYPTION_KEY`, `PAYNOW_INTEGRATION_ID/KEY`, `ZB_API_KEY/API_SECRET`, `PAYSTACK_SECRET_KEY` + sandbox flags), `composer require laravel/pennant` (+ its migration) if the Pennant-based plan features are kept, and the existing Pest tests under `tests/Feature/Billing` (port them first — they define the behaviour).

**B. Adopt aichatbot's tenancy conventions instead of my §4.1/§8.3 inventions:**
1. **`Account` is the billing root.** It supersedes my `subscriptions`/`billable` design: *the subscription is `accounts.plan_id + paid_until + trial_ends_at + pending_plan_*`.* Drop the `subscriptions`, `subscription_events` (except see B6) and the polymorphic `billable_*` columns from §8.3/§21.8. **Accounting firms** become `accounts.type = firm` (and clients `type = client`), still billed through the same `Account`.
2. **Staff vs client = `users.account_id IS NULL` vs set** (aichatbot's rule). Drop my `users.account_type` column; keep `EnsureUserBelongsToAccount` for billing/client routes and add the inverse guard (`EnsureUserIsStaff`) on `/api/v1/admin/*`.
3. **Businesses sit under an Account:** `businesses.account_id` (the owner's account, = who pays). `BelongsToAccount` scopes billing models (invoices, topups, usage); a separate `BelongsToBusiness` scope (§4.2) scopes ledger tables. **A user can be a member of businesses owned by other accounts** (invitations, accountants), so `users.account_id` can't be the ledger scope — only the billing scope.
4. **Invited team members** register with their own `Account`, but it must **not** start a trial or count as a client: create it with `type = member` (no plan, no trial, no billing pages) — otherwise every invitee consumes a free month and shows as a lead in admin analytics. Extend `AuthService::createAccountFor()` with this branch (the invitation token is already present at registration).
5. **Provisioning hook:** keep aichatbot's call point — `AuthService::register()` → `createAccountFor($user)` → `TrialService::startFor($account)` — and **add `BusinessProvisioner` there** (first business + book + seeded categories/modes), rather than a `Registered` listener. Check the social-login branch calls the same method (`SocialAuthenticationService` fires `Registered` itself; **[VERIFY]** it also creates an account) and that `StoreUserController` keeps `createAccount: false` for staff.
6. **History for analytics:** aichatbot has no plan-change history, but MRR/churn/conversion (§12.2) need it. Add a small append-only `account_billing_events` (`account_id`, `event` `trial_started|trial_ended|paid|renewed|upgraded|downgraded|lapsed|reactivated|refunded|comped`, `plan_id`, `amount_usd`, `invoice_id`, `created_at`) written by `BillingService`/commands/`PlanChangeService`. This is the only new table the billing core needs for analytics.

**C. Adapt to this product:**
| aichatbot | Cashbook SaaS |
|---|---|
| Plan quotas `message_quota`, `model_tier`, `max_reply_tokens` | Replace with entitlement keys (§8.2 / §21.8): `businesses.max`, `books.max_per_business`, `members.max_per_business`, `accounts.max_per_business`, `storage_mb`, `ai.*_per_month`, feature flags — store in `plans.features` json (+ a `limits` json), read through `Plan::allows()`/`Plan::limit()`; keep Pennant per-account caching + `forget()` on plan change. |
| Trial = free plan with `trial_months` | Trial = **`trial_days` (default 30)**; new column on `plans` (or setting `billing.trial_days`); trial plan has **all features unlocked**. When it ends: **read-only lock** (see below), not a downgrade to a working free plan. Keep the "one trial only" invariant: `trial_ends_at` is never cleared. |
| Trial anti-abuse keyed on website domain | `trial_records` keyed on **normalised email** (strip `+tag` and Gmail dots) and, if collected, **verified phone** (`granted_key` UNIQUE, same race-safe pattern); keep `blocked/flagged` and survive-account-deletion semantics. |
| Lapse → downgrade to free plan | Lapse → after grace, account becomes **`expired`: data readable & exportable, writes blocked (HTTP 402)** via a `subscription.writable` middleware that calls `Account::isCurrent()`. Keep the optional "fall back to a restricted Free plan" as a **[DECISION]** (`billing.expired_behavior = read_only | free_plan`). |
| Top-ups = extra *messages* (`message_count`, `accounts.extra_messages`) | Generalise to **add-on packs**: rename `message_count` → `quantity` + add `addon` (`ai_messages`, `ai_extractions`, `storage_mb`, …); balances in an `account_balances`/`usage_counters` table instead of one column. Keep the pricing rule "extra units cost exactly what they cost inside the plan" where it makes sense. |
| `price_usd` only, ZAR hard-coded in `BillingCurrencies` | Generalise `BillingCurrencies` to **N currencies** (USD base, ZAR, **ZWG**, others): settings table of `{code, symbol, rate_per_usd, enabled, round_up}`; `PaymentGatewayCatalog::CURRENCIES` becomes data-driven (`zb: [USD, ZWG]` — the ZB adapter already maps ZWG→924; Pesepay/Paynow per their docs **[VERIFY]**). Keep `usd_amount` + `exchange_rate` on every invoice. Reuse the same rate source as `fx_rates` (§21.1) for the *platform* rate. |
| `invoices.plan_id` NOT NULL, `kind` plan/topup | Keep; add `kind = adjustment` (admin manual) and nullable `plan_id` for add-ons-only invoices. |
| "Invoice" has no number/PDF | Add `number` (gap-free per-year sequence), `billing_details` snapshot, PDF/receipt email (§8.8) — not present upstream. |
| Reminder wording about bots | Re-word to the books/workspace context; keep `ReminderSender::once` idempotency table. |
| Notifications `RenewalInvoiceCreated`, `PlanDowngraded` | Port; add `TrialEnded`, `PaymentReceived`, `PaymentFailed`. |

**D. Gaps — upstream does NOT have these; build only if wanted, as small deltas on top of the ported code:**
1. **Manual / bank-transfer / send-money gateway** with proof upload and admin approval (a 5th `InvoiceGateway` value `manual` whose `charge()` returns no redirect and whose `pollStatus()` reads an admin-approved flag) — still goes through `confirmPayment()`.
2. **Pending-invoice sweep**: `confirmPayment()`'s docblock mentions "a redundant scheduled sweep" but only the *expire* job exists. Add `billing:poll-pending` (every 10–15 min) calling `confirmPayment()` on pending invoices < 7 days old — covers lost unsigned ZB/Pesepay callbacks.
3. **Maintenance-mode exemption**: aichatbot's `bootstrap/app.php` does **not** exempt `api/v1/billing/webhooks/*` from maintenance mode (verified) — add them (and the `*/complete` return page) to `preventRequestsDuringMaintenance` here.
4. **Refunds / chargebacks, coupons/promo codes, annual billing, saved-card auto-renew (Paystack authorisation), VAT lines, credit notes.** None exist upstream; all optional, schedule after launch. (Renewal-by-invoice is the proven model for this market; keep it as the default.)
5. **Webhook delivery log**: upstream keeps no record of raw callbacks. Add a lightweight `payment_callbacks` table (gateway, invoice ulid, headers subset, status of handling, received_at) for the Payments Console only — **never** used as proof of payment.
6. **Admin Payments console / revenue analytics / client management (§12)** — upstream has only the gateways + currencies admin pages. Build per §12 on top of `invoices` + `account_billing_events`.
7. **Cross-tenant ledger scope** (`BelongsToBusiness`, membership middleware): not present upstream (one account per user). Build per §4.2/§5.6.

## 24. Amendments to earlier sections (apply these edits mentally when reading §1–§22)
| Section | Change |
|---|---|
| §2 | Add a row: *Billing & gateways → exist in `../aichatbot`, port per §23.* |
| §4.1 | **Remove** `users.account_type`; use `users.account_id IS NULL` = staff. Keep the other new `users` columns. |
| §4.2 / §5.1 | `businesses.account_id` (billing owner) in addition to `owner_id` (Primary Admin). One account may own several businesses. |
| §6.2 | Provisioning from `AuthService::createAccountFor()` (not a `Registered` listener); invited members get a `member` account without trial. |
| §8 (all) | Superseded by §23 except §8.2 (entitlement catalogue, still valid as *content* of `plans.features/limits`) and §8.8 (invoice numbering/PDF — still to build). §8.3 state machine → replaced by account-derived states: `trialing` (`trial_ends_at >= today`, no payment yet), `active` (`paid_until >= today`), `grace` (paid_until passed ≤ grace days), `expired` (otherwise). §8.5 gateway interface → `ZimPaymentGateway` (`charge` / `pollStatus`). §8.6 gateway credentials → `.env` + `config/services.php`; catalog (enabled/name/logo/default) → settings JSON. §8.7 webhooks → per §23.3–23.4 (no inbox table; re-poll is the source of truth). |
| §12.1 | "Clients" = `accounts` of type client joined with their owner users; suspend = `accounts.suspended_at` (exists upstream) plus existing user lifecycle actions. |
| §12.3 | Gateways settings page + currencies page **already exist upstream** (port); add Payments console, invoices admin, plan editor (extend upstream's plan admin with limits/features). |
| §12.4 permissions | Keep upstream's `billing.invoices.view`, `billing.plan.manage` (client-side) and the admin plan/gateway permissions; add the new ones from §12.4 on top. |
| §13.5 scheduler | Replace my billing jobs with the five upstream `billing:*` commands + `billing:poll-pending`. |
| §14.2 tests | Port upstream `tests/Feature/Billing/*` and `AccountScopeIsolationTest`/`ClientSettingsIsolationTest` first; they become the regression baseline for tenant + billing behaviour. |
| §17 deps | Add `codevirtus/pesepay`, `laravel/pennant` (if kept). Remove "gateway credentials in settings UI" guidance. |
| §21.8 | Firms/white-label bill through `Account` (`type = firm`), not a polymorphic billable. |

## 25. Revised phase order for billing (replaces §22 Phases 3–4)
* **Phase 3 — Port the billing core** (module `billing`): migrations (squashed), `Account`/`Plan`/`Invoice`/`TrialRecord`, `BelongsToAccount`, `EnsureUserBelongsToAccount`, `AuthService::createAccountFor` + `TrialService`, `BillingService` with a **fake gateway** first, plan/limits/features adapted (§23.8-C), `subscription.writable` read-only lock, `account_billing_events`, the five lifecycle commands, reminders, customer billing API. **DoD:** ported upstream billing tests green; trial → expire → lock → export works; limits enforced on Phase 1–2 endpoints.
* **Phase 4 — Port the gateways**: Pesepay, ZB Smile&Pay, Paynow, Paystack adapters + catalog + currencies + admin gateway/currency endpoints; webhook routes; **maintenance exemption**; add `billing:poll-pending`; generalise currencies (ZWG); optional `manual` gateway. **DoD:** sandbox payment per gateway activates an account; forged/duplicate/out-of-order callbacks are harmless; ZB duplicate-order retry works; Paystack signature check enforced.
All other phases (0–2, 5–13) are unchanged except where §24 says so.

## 26. Questions the port raises — RESOLVED (see §0.1; kept for history)
18. Keep **Paynow** as a fourth gateway? [yes — already coded; leave it switchable in the catalog].
19. Is **ZWG** a billable currency at launch (ZB supports code 924; others untested)? [offer USD + ZAR first; enable ZWG after a ZB sandbox test and a decided rate policy].
20. Trial plan: reuse the "free month" mechanism with `trial_days = 30`, then read-only lock? [yes; `billing.expired_behavior = read_only`].
21. Are Pesepay/Paynow/ZB production credentials the same merchant accounts as aichatbot's? If so keys can be copied; webhook/return URLs must be re-registered for the new domain **[VERIFY with each provider]**.
