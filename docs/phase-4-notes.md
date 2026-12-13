# Phase 4 — Payment gateways (module `billing`): notes

Ports the four aichatbot gateways onto the Phase 3 billing core (plan §23–25). Adapters implement `PaymentGateway`; they never touch the database. `BillingService::confirmPayment` still decides what is paid by re-polling the provider with data WE stored.

## What was added

| Area | Files |
|---|---|
| Adapters (`app/Services/Billing`) | `PesepayGateway`, `PaynowGateway`, `ZbGateway`, `PaystackGateway`, `GatewayUrls` |
| Catalogue | `GatewayCatalog` (label, billing currency, "configured?", rate + quote), `GatewayResolver` now offers a gateway only when its credentials are set |
| Webhooks | `POST api/v1/billing/webhooks/{pesepay\|paynow\|zb}/{invoice}` and `POST …/webhooks/paystack` (`WebhookController`), throttled `billing-webhook` (120/min/IP) |
| Maintenance | `bootstrap/app.php` exempts `api/v1/billing/webhooks/*` so a payment made during `artisan down` is recorded |
| Polling | `billing:poll-pending` bounded: only invoices inside their lifetime and older than a minute, oldest first, max `billing.poll_batch` (200) per run, one failure never stops the rest |
| Config | `config/services.php` (pesepay, paynow, zb, paystack), `billing.rates.ZAR`, `billing.poll_batch`; `.env.example` keys |
| Packages | `codevirtus/pesepay` 1.0.3, `paynow/php-sdk` 1.0.5 (same as aichatbot) |

## Behaviour worth knowing

* **Offered only when configured.** `GET billing/gateways` now returns `{id, label, currency}` for each gateway with credentials. Paystack also needs `BILLING_ZAR_PER_USD`; without a rate it stays off.
* **Currencies.** Plans are priced in USD. Pesepay, Paynow and ZB bill USD; Paystack bills ZAR at the configured rate (rounded half-up, 2 dp). The invoice stores `amount`, `currency`, `usd_amount` and `exchange_rate`. Switching a pending invoice to another gateway re-quotes it. ZWG is **not** offered (ZB supports code 924; needs a rate policy and a sandbox test).
* **Webhooks are never believed.** They only say *which* invoice to ask the provider about. A forged body, a duplicate, or an out-of-order call changes nothing unless the provider itself reports the invoice paid for the right amount. Known invoice → 204 (so providers stop retrying); unknown invoice, or one that belongs to a different gateway → 404. Paystack additionally needs a valid `x-paystack-signature` (HMAC-SHA512 of the raw body), else 401.
* **Stored poll URLs are checked** before they are fetched (only paynow.co.zw over https, only the configured ZB environment, only api.paystack.co), so a tampered row can't make the server call another host.
* **ZB retry:** each checkout attempt uses a fresh order reference (invoice ulid + suffix) because ZB rejects a repeated reference; `poll_url` always points at the latest attempt. A ZB reply about a different order is ignored.
* **Return URL** is the client app: `APP_CLIENT_URL/billing/invoices/{ulid}/return`.
* **Bug fixed on the way:** the transient `redirect_url` was stored as a model attribute and broke the next `save()`; it is now a plain property.

## Deferred / not built

* **Sandbox runs.** No sandbox credentials were available, so every gateway is tested against faked HTTP (and a stub Paynow client) only. The Pesepay adapter is ported but has no automated test (its SDK makes raw cURL calls). **[VERIFY]** each provider's status-reply shape, callback behaviour and registered URLs in its sandbox before going live — especially ZB's status-check reply, which is not documented in detail.
* **Manual gateway** (bank transfer, staff approval) and **refunds**, **invoice PDF / receipts**, **webhook inbox table**, **admin gateway/currency endpoints** — Phase 5 (admin console) / later.
* ZWG, live FX rate sources (Phase 10; the ZAR rate is a config value), reconcile/dunning jobs beyond the Phase 3 commands.
* OpenAPI not updated; PostgreSQL unverified.

## Tests and results

* `tests/Feature/Phase4/GatewaysTest.php`: 16 tests — configured-only offering, Paystack off without a rate, ZAR quote + cents sent to Paystack, re-quote on gateway switch, ZB pay + retry with a new order reference, wrong-order and short-amount replies rejected, foreign poll URL never fetched, forged/duplicate webhooks harmless, unknown/mismatched gateway 404, Paystack signature enforced, Paystack wrong reference/currency rejected, provider outage stays pending, refused checkout marks the invoice failed, Paynow host allow-list and paid statuses, webhooks reachable in maintenance mode, bounded poll sweep.
* Full suite: **778 tests, 777 passed, 1 skipped.** Pint clean; Larastan clean except the pre-existing `SessionService.php:47`.
* `phpunit.xml` now sets `APP_URL=http://localhost`: the project's `.env` had `APP_DOMAIN=` empty, which made `APP_URL` an invalid `https://` and broke every HTTP test (see the note to the owner).

## Definition of Done (plan §25 Phase 4)

- [x] Forged / duplicate / out-of-order callbacks are harmless
- [x] ZB duplicate-order retry works
- [x] Paystack signature check enforced
- [x] Maintenance exemption; bounded `billing:poll-pending`
- [ ] A **sandbox** payment per gateway activating an account — needs sandbox credentials
- [ ] Refunds, manual gateway, ZWG, health checks — deferred as listed
