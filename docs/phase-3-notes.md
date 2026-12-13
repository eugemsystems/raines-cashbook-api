# Phase 3 — Billing foundation (module `billing`): notes

Implements Phase 3 of [SAAS-BACKEND-PLAN.md](SAAS-BACKEND-PLAN.md) (§0.1, §16, §23–25): accounts, plans, 30-day trial, invoices, entitlements and the read-only lock. Real gateways, the maintenance exemption and `poll-pending` hardening are Phase 4; the admin console is Phase 5.

## What was added

| Area | Files |
|---|---|
| Tables | `2026_12_07_100000_create_billing_tables`: `plans`, `accounts`, `users.account_id`, `businesses.account_id`, `invoices`, `invoice_counters`, `trial_records`, `account_billing_events` (append-only), `billing_reminders` |
| Models / enums | `Plan`, `Account`, `Invoice`, `TrialRecord`, `AccountBillingEvent`, `BillingReminder`; `InvoiceStatus`, `InvoiceGateway` |
| Services (`app/Services/Billing`) | `AccountProvisioner`, `TrialService`, `EntitlementService`, `BillingService`, `GatewayResolver`, `FakeGateway`, `InvoiceNumbers`, `BillingEvents`, `SubscriptionSummary`, `BillingMaintenance` |
| Middleware | `subscription.writable` (402 on writes when expired/suspended), `billing.account` (403 for staff/unprovisioned) |
| API | `routes/billing.php`: `GET billing/public/plans`, `plans`, `account`, `gateways`, `invoices`, `invoices/{id}`, `invoices/{id}/status`; `POST invoices`, `invoices/{id}/checkout`. `GET me/context` now returns `subscription` |
| Commands (scheduled) | `billing:poll-pending` (5 min), `expire-stale-invoices` (hourly), `renew-expiring-accounts` (06:00), `send-reminders` (08:00), `lapse-accounts` (00:10) |
| Seeder | `PlanSeeder` (trial, starter $5, business $15, pro $39 — placeholder numbers) |
| Wiring | Business creation makes/uses the owner's account and starts the trial; limits enforced for businesses, books, money accounts, members (+pending invitations), custom fields; ownership transfer moves `account_id` and checks the new owner's limit |

## Behaviour worth knowing

* **State is derived**, never stored: trialing / active / grace (7 days, full service) / expired. Dates compare as whole calendar days, so the last trial/paid day still writes.
* **Expired = read-only**: writes answer 402 `subscription_required`; reads and exports keep working; nothing is ever deleted. Deleting a business is exempt from the lock.
* **One trial per person**: `trial_records` keyed on the normalised email (`+tag` stripped, Gmail dots ignored); a repeat sign-up is recorded as blocked and starts expired. Invited members get a `member` account with no trial.
* **Payments**: gateways only talk to the provider. `confirmPayment` re-polls the gateway, checks the amount, locks invoice and account, extends from `max(paid_until, today)` + 1 month, numbers the invoice gap-free (`INV-YYYY-000001`) and writes a history event. Idempotent from any caller.
* **Limits**: a missing limit means unlimited; per-account `limit_overrides` win. A business with no account is unrestricted.
* **Tests seed `PlanSeeder`** for every Feature test (`tests/Pest.php`), because creating a business now starts a trial. `BILLING_FAKE_GATEWAY=true` in `phpunit.xml`; it is off by default, so without it checkout answers 422 "Online payments are not available".

## Deferred / not built

* Real gateways (Paynow, Pesepay, ZB, Paystack), webhooks, `poll-pending` hardening, maintenance exemption — Phase 4.
* Admin plan editor, account suspension UI, MRR/churn reports — Phase 5.
* Scheduled downgrades / `PlanChangeService`, add-on top-ups and usage counters, Pennant flags, multi-currency invoices (USD only), `ManualGateway`, entries-per-month metering, storage quota enforcement.
* OpenAPI not updated. PostgreSQL unverified.

## Tests and results

* `tests/Feature/Phase3/BillingTest.php`: 25 tests — trial start and day-boundary, duplicate-email block, time-travel lock (reads and data survive), grace, entitlements (books, businesses, override, feature gate), fake-gateway payment, idempotent confirm, short payment, invoice reuse/numbering, early renewal, tenant scoping and 403s, `me/context`, member accounts, lapse/reminder/expiry/renewal commands, suspension.
* Phases 1–3: 99 tests, 98 passed, 1 skipped. Full suite: **759 tests, 729 passed, 29 failed** — the same 29 environmental failures as before (unbuilt Vite assets, 2 × API docs 404).
* Pint clean; Larastan clean except the pre-existing `SessionService.php:47`.

## Definition of Done (plan §25)

- [x] Billing behaviour ported (fake gateway only) and green
- [x] Trial → expire → lock → export works, with time-travel tests
- [x] Limits enforced on Phase 1–2 endpoints
- [ ] Real gateways, OpenAPI, PostgreSQL — not done
