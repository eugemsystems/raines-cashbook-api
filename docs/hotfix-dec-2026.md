# Hotfix, December 2026: critical fixes on `main`

Branch `hotfix/critical-fixes-dec-2026` in both repos (`cashbook-api` and `cashbook-front`), cut from `main`.
This note is for the staging agent: what changed, and where `main` differs from staging naming.

## Migrations (additive, reversible)

| File | Adds | Down |
|---|---|---|
| `2027_01_05_100000_add_currency_per_cashbook.php` | `businesses.extra_currencies` (json, null); `books.currency` (char 3, null), back-filled from `businesses.currency` | drops both |
| `2027_01_05_100100_add_tax_per_invoice_line.php` | `tax_codes.zimra_tax_id` (null), `tax_codes.effective_from` (date, null); `sales_documents.prices_include_tax` (bool, default false); seeds Standard 15.5%, Zero-rated and Exempt tax codes for every business that lacks them | drops the columns (seeded codes stay: they are ordinary rows) |

Nothing is converted or deleted. Old invoices keep their single `tax_rate`; old entries keep `base_amount_minor`.

## Naming: `main` against staging

| Staging | `main` (kept, already existed) |
|---|---|
| `tax_codes.rate`, `type`, `active` | `tax_codes.rate_bps` (basis points), `kind` (output, input, exempt, zero_rated), `is_active` |
| transfers `amount_in`, `currency_in` | transfers `amount_from_minor`, `amount_to_minor`, `fx_rate`; the account carries the currency |
| `currency` ISO columns, `extra_currencies`, `tax_codes`, `tax_code_id` on invoice lines | same names |

Invoice lines live in `sales_documents.items` (json). A line in per-line tax mode stores `tax_code_id`, `tax_name`, `tax_rate_bps`, `tax_kind`, `net_minor`, `tax_minor`.

## New helpers

- `LedgerSummaryService::sumByCurrency(Builder $entries, ?string $first)`: the one helper that sums entries, grouped by `entries.currency` (main currency first). `LedgerSummaryService::totals()` returns the main line plus `by_currency`.
- `Business::currencies()`: main currency first, then `extra_currencies`.
- `Book::currencyCode(?Business)`: the cashbook's currency, falling back to the business's.
- `DefaultTaxCodes::seedFor(int $businessId)`: the Standard, Zero-rated and Exempt codes (also called from `BusinessDefaults::seed`).
- `SalesDocument::hasLineTax()`, `SalesDocument::taxBreakdown()`: one row per tax code, or a single legacy row.
- `CreditLedger::totalsByCurrency()`.
- `CoachService::configured()`, `CoachService::availability(Business)`.
- `BusinessCurrencyService::hasData()`, `relabel($business, $currency, $typedName)`.

## Rules

- **H1 Currency Lite.** A cashbook has one currency. Its entries must use an account in that currency; with no account given, the default or first one in that currency is used, else `Cash {CODE}` is created. Move or copy across currencies is refused (`currency_mismatch`). Book cached totals are in the book's currency (`amount_minor`). With no FX rate, an entry still saves, with `base_amount_minor` 0 and `fx_rate` null. A currency must be in `Business::currencies()` before a cashbook, invoice or credit uses it. An extra currency cannot be removed while a cashbook or a funded account uses it (`currency_in_use`).
- **H2 Main currency.** Locked once `hasData()` (`currency_locked`). The escape hatch needs `currency_confirm_name` equal to the business name (`currency_confirm`), Primary Admin only (403), relabels only rows in the old currency, never converts, and writes `business.currency_relabelled` to the audit log.
- **H3 ZIMRA.** Receipts go in the document's own currency, with taxes grouped per ZIMRA tax id (code's `zimra_tax_id`, else exempt to the null-percent tax, else rate match). Credit notes reuse the original receipt's currency, lines and taxes, negated. Currencies outside the device's `currencies`, or `ZIMRA_CURRENCIES` (default `USD,ZWG`), are refused (`zimra_currency`).
- **H4 Tax per line.** Exclusive: tax = round(total × bps / 10000). Inclusive: tax = round(total × bps / (10000 + bps)), net = total − tax. Exempt and zero-rated are 0. Unknown or inactive codes fail validation.
- **H5 Ask AI.** `my-access` returns `ai: {available, reason}` (`not_configured`, `plan`, `turned_off`). Daily cap `COACH_DAILY_LIMIT` (default 50), timeout `COACH_TIMEOUT_SECONDS`; a failed answer is refunded (`coach_unavailable`). Env is documented in `.env.example` and the README.
- **AI key pool (added with H5).** New table `ai_keys` (migration `2027_01_06_100000_create_ai_keys_table.php`, encrypted `secret`). `App\Services\Ai\AiKeyPool::send($provider, fn ($key) => Http::...)` tries keys least-used-first; 429 rests the key (Retry-After, Gemini `retryDelay`, or until midnight Pacific for a per-day quota), 401/403 rests it an hour, 5xx and connection errors try the next key; all resting throws `AiKeysBusy`. Keys from `GEMINI_API_KEY` / `ANTHROPIC_API_KEY` / `GROQ_API_KEY` (comma-separated) join the pool. Used by both coach models and `FreeAiReader`. Admin: Cashbook > AI > API keys (`/api/v1/admin/ai-keys`, `coach.settings.manage`, audit-logged, only the last 4 characters are ever returned).
- **H6 Plan cards.** One list (`CARD_LIMITS`, `CARD_EXTRAS` in `src/lib/plan-format.ts`) gives label and value pairs; unit test `tests/plan-cards.test.mts`.
- **H7 Cashbook settings.** `PATCH books/{book}` accepts `currency` (refused once it has entries), `default_category_id`, `default_payment_mode_id`. `BookResource` adds `currency`, `currency_locked`, both defaults.

## Every place that sums money, and what it does now

| Where | Now |
|---|---|
| Cashbook summary (`entries/summary`), book list, book cached totals | the book's currency |
| Business cashbooks page totals | one line per currency |
| Money accounts totals | one line per currency |
| Transfers | cross-currency asks amount out and amount in, shows the rate |
| Reports (`ReportBuilder`, `DetailedReport`) | one currency per report; `meta.currency`, `meta.currencies`; `currency` filter |
| Evening summary (`DailySummaryService`) | per-currency lines, per-book in book currency, credit per currency; budgets main only |
| Who Owes Me (`CreditController`, `CreditLedger`) | balances per contact and currency; `totals_by_currency`, `sides_by_currency` |
| Invoices list (`SalesController::index`) | `totals_by_currency`; rows carry `currency` |
| Invoice payment (`SalesService::pay`) | only into a cashbook in the invoice's currency |
| Cash-up | the book's currency |
| Budgets | main currency only (noted on screen) |
| Accountant portal health (`FirmsController::health`) | `cash_by_currency`; `cash_position_minor` is the main currency |
| Ask AI tools (`CoachTools`) | every amount carries its currency; the prompt forbids mixing |
| Cash outlook, anomalies | already per money account (one currency); unchanged |
| Stock value | unchanged (stock prices stay in the main currency; an invoice line in another currency says so) |
| Unrealised FX (`FxExposureService`) | unchanged, uses `base_amount_minor` |

## Screens changed (cashbook-front)

- Business › Cashbooks: totals per currency, currency chip per book, currency choice in **Add book** (`?new_book=ZWG` opens it).
- Cashbook: gear opens **Cashbook settings** drawer (`book-settings.tsx`); entry drawer pre-fills the defaults; currency chip in the title.
- Money accounts: currency for a new account, totals per currency, two-amount cross-currency transfer.
- Business Settings: main currency locked with message; **Other currencies used** with **Start a … cashbook**; owner-only relabel with typed name; new **Tax** tab (`settings/tax.tsx`).
- Invoices: currency select, tax code per line, **Prices include tax**, totals per code, list totals per currency, payment only to same-currency cashbooks or "Create a … cashbook first"; invoice paper shows tax per line and breakdown.
- Who Owes Me: totals per currency, currency choice; person page tabs per currency, cashbooks filtered by currency.
- Budgets: main-currency note.
- Ask AI: hidden without a key; **Coming soon** card; upgrade message for plans without it.
- Home page plan cards (H6).

## Tests

`tests/Feature/Hotfix/CurrencyAndTaxTest.php` (tax code seeding, `sumByCurrency`, reports per currency, line tax maths, legacy invoices, invoice currency and payment, Who Owes Me per currency, ZIMRA USD and ZWG with mixed tax, credit note, blocked currency), plus updates in `Phase1/BusinessesTest`, `Phase2/CashbooksTest`, `Phase7/CoachTest`, `Phase10/InsightsTest`, `Phase12/InsightsExtrasTest`. Front: `npm test`.
