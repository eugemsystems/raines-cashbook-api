# Phase 5 — Admin console (modules `clients`, `analytics`, `announcements`, + `billing` admin): notes

Backend APIs for the operator, plan §12. All routes are `/api/v1/admin/…` behind `auth:sanctum`, `ip.allowlist` and a permission; customers hold no permissions so they get 403. Every mutation writes the audit log (who, what, why); subscription changes also write the account's billing history. The admin *pages* are for the frontend phase.

## What was added

| Area | Files |
|---|---|
| Tables | `2026_12_08_100000_create_admin_console_tables`: `client_notes`, `client_tags` (+ `account_client_tag`), `announcements`; `invoices` gained `refunded_amount/refunded_at/refund_reason`, `manual_reference`, `voided_at`; invoice status `void` |
| Clients (`/admin/clients…`) | search/filter/sort list (name, email, phone, status, plan, tag, trial-ends-in-N-days, signup range, revenue, #businesses), detail page (subscription, limits, businesses with members/books/entries, invoices, history), audit trail, notes, tags, **extend trial**, **comp plan**, **change plan**, **limit overrides**, **suspend / reactivate**, **bulk** extend/suspend/reactivate |
| Billing admin (`/admin/billing…`) | plans list/create/update (never deleted — retire with `is_active=false`), payments console (filter by status/gateway/currency/date/search/"needs approval"), payment detail + timeline, **re-verify**, **approve / reject manual payment**, **refund** (partial/full, optional end-of-access), **void** |
| Manual gateway | `ManualGateway` (bank transfer; on with `BILLING_MANUAL_GATEWAY`), customer `POST billing/invoices/{id}/proof`, staff approve through `BillingService::settle` |
| Analytics (`/admin/analytics/…`) | `overview` (accounts by state, signups, trials ending, MRR/ARR/ARPU, comped MRR, revenue gross/refunded/net, trial→paid conversion, churn, pending/manual-to-approve), `revenue` (by day/week/month × gateway/plan/currency), `funnel` (signup → first entry → invited member → checkout → paid), `gateways` (success rates) |
| Announcements | CRUD under `/admin/announcements`; `GET /announcements/active` shows a customer the live banners aimed at their plan / state / country |
| Permissions | `clients.accounts.{view,update,moderate,billing_override}`, `billing.{plans.manage,payments.view,payments.approve,payments.refund,invoices.manage}`, `analytics.sales.view`, `announcements.items.manage`. Money ones (`billing.plans.manage`, `payments.approve`, `payments.refund`, `clients.accounts.billing_override`) are in `never_lent` |
| Roles | new seeded roles **finance** (payments, refunds, analytics, read clients) and **support** (look up, notes/tags, suspend, read payments); editable in the UI like the others |
| Services | `ClientAdminService`, `ClientPresenter`, `AnalyticsService`; `BillingService` gained `settle`, `reject`, `void`, `refund` (settle is the single place that activates a plan: gateways and staff both go through it) |

## Behaviour worth knowing

* **Status filter is SQL**, same rules as `Account::status()` (`Account::scopeWithStatus`), so lists and the account screen agree.
* **Provider payments can't be approved by hand** (422): only the provider's own answer settles them; use re-verify. Only manual invoices can be approved/rejected.
* **Comp** and **approve** and **refund** also need a freshly confirmed password (`api.password.confirm`, 423 otherwise).
* **Comped accounts** (a paid plan with no paid invoice covering it, e.g. comp, or a later date than the last payment) are counted in `comped_accounts` / `comped_mrr_usd`, not in MRR.
* **Refund records, it does not move money**: the money goes back through the provider's dashboard or by hand; this keeps invoice, history, analytics (net revenue) and optionally access correct. Provider-API refunds are not wired.
* **Extend trial** counts from the later of today and the trial end and also revives an expired trial; it refuses a client on an active paid plan.
* **Support can suspend in bulk but not extend trials**; the bulk endpoint checks the permission per action.
* Permissions are three-part names (`group.area.action`) because the kit's own test enforces that; the plan's two-part names were adapted (`clients.view` → `clients.accounts.view`, `announcements.manage` → `announcements.items.manage`). The plan's `billing-admin` and `sales-analytics` modules became permissions in `billing` and a module `analytics`.

## Deferred / not built

* **Coupons**, exchange-rates admin, invoice PDF / credit notes / resend, webhook inbox + replay, gateway settings page with test-connection — later.
* **Client export / impersonation / CSV export of the list, send message, merge accounts, ownership transfer on a client's behalf** — the existing user tools (`core.users.*`, impersonation) still apply to the owner user; not re-exposed here.
* **`metrics_daily` snapshots, cohort retention, DAU/WAU/MAU, usage and storage charts, Coach cost** — analytics are computed live (fine for thousands of accounts; add snapshots if slow). No UTM/source tracking.
* **Announcement fan-out** by email/push (banners only), `Support` tickets and content (later phases).
* The customer-facing OpenAPI is not updated; PostgreSQL unverified.

## Tests and results

* `tests/Feature/Phase5/AdminConsoleTest.php`: 32 tests — access (customers/anonymous refused; finance vs support slices; never-lent), client search/filters and literal LIKE, detail page, extend trial (+audit, revive expired, refuse paying), comp (+confirm password, MRR vs comped), limits honoured by entitlements, suspend/reactivate effect on writes, notes/tags isolation, bulk with per-item results and per-action permission, plan CRUD and retirement, manual payment proof → approve (double approve harmless) / reject, provider payment can't be hand-approved, partial/full refund limits and net revenue, void, refund permission + password, payment filters/no secrets, MRR/ARR/ARPU/revenue grouping, funnel and gateway rates, churn after lapse job, date-range validation, announcement targeting/windows/permissions, module-off 404.
* Updated kit tests for the new counts: seeded permissions 42 → 53, shared module keys.
* Full suite: **810 tests, 809 passed, 1 skipped.** Pint clean; Larastan clean except the old `SessionService.php:47`.

## Definition of Done (plan §16 Phase 5)

- [x] Find any client; see trial / plan / payments / usage
- [x] Extend a trial, comp a plan, approve a manual payment, refund — all audited
- [x] Revenue / MRR / conversion / churn data
- [ ] Impersonate read-only from the client page (existing impersonation of the owner user still works), client export, coupons, snapshots — deferred as listed
