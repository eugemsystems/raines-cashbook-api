# Phase 0 — Foundations: notes

Implements Phase 0 of [SAAS-BACKEND-PLAN.md](SAAS-BACKEND-PLAN.md) (§0.1 final build order). No endpoints and no tables other than the `users` columns were added; everything here is infrastructure that Phases 1–4 build on.

## What was added

| Area | Files | Notes |
|---|---|---|
| Money | `app/Support/Money/{Currency,Money,AmountParser,InvalidAmountException}.php`, `config/platform.php` | Integer minor units only. Currencies (USD, ZWG, ZAR, EUR, GBP, BWP, ZMW, MZN, KES, NGN, GHS, INR) and their decimal places live in `config/platform.php`. `AmountParser` is a hand-written BCMath recursive-descent parser (no `eval`): `+ - * / ( )`, `x`/`×`, thousands commas, half-up rounding once at the end, max length/depth/size guards, configurable max amount. `Money::toArray()` gives the API shape `{amount_minor, currency, formatted}`. |
| Tenancy | `app/Support/Tenancy/CurrentBusiness.php`, `app/Concerns/BelongsToBusiness.php` | `CurrentBusiness` is registered **scoped** (reset per request/job) and holds only the business id; `run($business, fn)` restores the previous value even on exceptions. `BelongsToBusiness`: reads are filtered when a business is set (no filter when none is set — console/admin paths must use `forBusiness()`); **writes fail closed** (no `business_id` ⇒ `LogicException`); `business_id` is immutable once saved. |
| Idempotency | `app/Http/Middleware/EnsureIdempotency.php`, alias `idempotent` in `bootstrap/app.php` | Optional `Idempotency-Key` header on mutating requests; first response is stored 24 h and replayed (`Idempotency-Replayed: true`); same key + different request ⇒ 422 `idempotency_key_reused`; in-flight ⇒ 409; keys scoped per user/IP; 5xx not stored. |
| 402 handling | `app/Exceptions/{PaymentRequiredException,EntitlementExceeded,SubscriptionRequired}.php` | Rendered as HTTP 402 with `code` (`entitlement_exceeded` / `subscription_required`) and `message`; not reported/logged (`dontReport`). `EntitlementService` and the `subscription.writable` middleware that throw these arrive in Phase 3. |
| Rate limiters | `FortifyServiceProvider` | `entries.write`, `imports`, `exports`, `coach`, `invitations` (per business when the route has a `business` parameter, else per user/IP). `billing-webhook` / `billing-public-plans` are defined by the billing module in Phase 3/4. |
| Hash chain | `app/Support/Audit/HashChain.php` | `hash(prev, payload)` = SHA-256 of `prev` + canonical JSON (keys sorted recursively); `firstBreak(rows)` returns the first tampered/deleted/reordered position. Used by entry revisions in Phase 2. |
| FX skeleton | `app/Services/FxService.php`, `app/Services/Fx/{FxRateSource,FxRateUnavailable}.php` | Same-currency = rate 1; otherwise asks registered `FxRateSource`s in order (none yet) and throws `FxRateUnavailable` rather than inventing a rate. `convert()` returns the converted `Money` **and the applied rate** for snapshotting. |
| Users | `database/migrations/2026_12_04_100000_add_saas_columns_to_users_table.php`, `User` model | `country`, `locale`, `last_seen_at`, `onboarding_completed_at`, `last_business_id` (no FK until Phase 1), `signup_source` (json). **No `account_type` column** (plan §24: staff = no account; arrives with `accounts` in Phase 3). |
| Demo modules | `config/modules.php`, `.env.example`, `phpunit.xml` | `notes` and `todos` default to **disabled** (`MODULE_NOTES_DEFAULT_ENABLED` / `MODULE_TODOS_DEFAULT_ENABLED`, default `false`). `phpunit.xml` sets both to `true` so the template's own tests keep passing. An admin toggle in the settings table still overrides. |
| Config/env | `.env.example` | `PLATFORM_DEFAULT_CURRENCY=USD`, `PLATFORM_DEFAULT_TIMEZONE=Africa/Harare`. |

## Tests added (111 in the Phase 0 set, all passing)

* `tests/Unit/Support/` — `AmountParserTest` (valid/invalid tables incl. injection strings, rounding, exponents, limits), `MoneyTest`, `HashChainTest` (tamper/delete/reorder detection), `FxServiceTest`.
* `tests/Feature/Phase0/` — `TenancyScopeTest` (cross-tenant read/update-by-id isolation, fail-closed create, immutable business_id, `run()` restore, scoped container), `IdempotencyTest`, `PaymentRequiredTest`, `PlatformFoundationsTest` (columns, limiters, config).

## Baseline and results

* Template baseline (before any change): **550 tests, 521 passed, 29 failed.** After Phase 0: **660 tests, 631 passed, the same 29 failed** — no regressions, 110 new passing tests.
* The 29 pre-existing failures are environmental, not caused by this work: 27 are "Vite manifest not found" / "Not a valid Inertia response" (the frontend has not been built: `npm install && npm run build` was not run), and 2 are `ApiDocumentationTest` returning 404 for the Swagger UI / OpenAPI routes. They should be re-checked once assets are built.
* Pint: clean. Larastan (level 7): clean for all new code. **One pre-existing error remains** in the template's `app/Services/SessionService.php:47` (return-type covariance) — untouched.
* Not verified: the new migration was only run on SQLite (the test database). It uses only portable column types, but it has **not** been run against PostgreSQL (no local pgsql database was configured for this session).

## Decisions / things to know

* `phpstan.neon` has one scoped `ignoreErrors` entry for `trait.unused` on `app/Concerns/BelongsToBusiness.php`, because no model uses the trait until Phase 1/2. **Remove it as soon as a model uses the trait.**
* `BelongsToBusiness` is intentionally fail-open on reads when no business is set (same trade-off as the sibling project's `BelongsToAccount`). The real access control is the `business.member` middleware (Phase 1); queued jobs, commands and admin code must scope explicitly (`CurrentBusiness::run()` / `forBusiness()`).
* `AmountParser` treats a comma as a thousands separator only in a well-formed group (`1,000`, `12,345,678.50`); `5,5` is rejected rather than guessed. Exponent notation (`1e5`) and hex are rejected.
* Deferred from the Phase 0 list in the plan because their prerequisites don't exist yet: the `staff` guard / `EnsureUserBelongsToAccount` (needs `accounts`, Phase 3); `billing.*` settings definitions (need their permissions, Phase 3); the `subscription.writable` middleware and `EntitlementService` (Phase 3); wiring `Idempotency-Key` to endpoints (Phase 2/4).
* No OpenAPI changes: Phase 0 adds no endpoints. The `Idempotency-Key` header and the 402 error shape should be documented in `resources/openapi/openapi.yaml` when the first endpoint using them lands (Phase 2).

## Environment notes for whoever continues

* `composer install` was run in this checkout (no `vendor/` existed). Its post-install `package:discover` needs a database to boot; it succeeds with `DB_CONNECTION=sqlite DB_DATABASE=:memory:` set in the shell. No `.env` file was created.
* Run tests with `vendor/bin/pest`; lint with `vendor/bin/pint --parallel`; static analysis with `vendor/bin/phpstan analyse --memory-limit=1G`.

## Definition of Done (plan §16 Phase 0)

- [x] Shared building blocks built and unit-tested (`Currency`/`Money`/`AmountParser`, `CurrentBusiness`, `BelongsToBusiness`, idempotency middleware, 402 exceptions, rate limiters, hash chain, FX skeleton).
- [x] `notes`/`todos` disabled by default; `users` columns added.
- [x] No regressions versus the template baseline; Pint and Larastan clean for new code.
- [ ] `composer ci:check` end-to-end: not run as one command — `npm run check` / `types:check` need `npm install`, and 29 template tests fail until the frontend is built (see above).
