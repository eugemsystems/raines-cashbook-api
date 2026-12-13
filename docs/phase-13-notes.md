# Phase 13 — AI assist

Plan §21.6. Module `ai-assist`; plan feature `ai_assist`, limits `ai.suggestions_per_month` (500) and `ai.extractions_per_month` (50) on the paid plans (the seeder does not change existing plan rows). Everything is a **suggestion**: no endpoint here writes to the ledger.

## Provider
`AiGateway` wraps the same `CoachModel` as Coach (model id and API key from Settings > Coach / `config('coach.model')`, `services.anthropic.api_key`). The model must answer by calling a `submit` tool with a JSON schema; only that tool input is used. **Not yet run against the real API** (no key yet) — only against a scripted fake model. Every call is metered in `ai_usage` (kind, model, tokens, cached); quotas count non-cached rows per business per calendar month. Circuit breaker: 3 consecutive failures pause the model for 5 minutes (config `ai.*`); rules and history keep working.

## Endpoints (`/businesses/{b}/ai/…`)
- `POST suggest-category {items:[{description, type: in|out, amount_minor?, contact_id?}]}` (≤ 25, `entries.create`): per item `{category_id, tax_code_id, contact_id, confidence, source: rules|history|ai|none, reason, suggestion_id}`. Precedence: **entry rules** (phase 11, `create` or `statement` triggers) → **history** (same contact, or same remark: most frequent category, needs ≥ 2 samples) → **model** for what is left, in one batched call. The model sees only the description (cut to 200 chars), the direction and the business's category names. A category for the wrong direction or an unknown id is dropped. Identical descriptions are cached 30 days (shown as `cached` usage).
- `POST extract-receipt` (multipart `file`: JPG/PNG/WebP/PDF ≤ 5 MB): vision call → `{status: draft, vendor, date, currency, total, tax, line_items, confidence, suggested_entry}`. Server-side validation turns anything unreadable into `null`. Needs the plan feature (402 otherwise) and quota.
- `POST reconciliations/{r}/lines/{l}/ai-match` (`reconcile`): up to 15 unreconciled same-direction entries within ±15 days, sent as anonymous tokens with amount/date/remark; returns a ranking with confidence and reason, `auto_confirm: false`. Never confirms a match.
- `POST suggestions/{id}/feedback {status: accepted|rejected|edited, category_id?}`: stored for metrics; after 3 accepts of the same description and category the response includes a ready-to-post `rule_proposal` for the rules API.
- `GET usage`: enabled flag, used/limit per quota, cached answers, acceptance rate.

## Tables
`entry_suggestions` (kind, input hash/text, suggestion json, confidence, source, status, decided by/at) and `ai_usage`.

## Tests
`tests/Feature/Phase13/AiAssistTest.php` (8): precedence and minimal data to the model, cache + wrong-direction filter, failure fallback and circuit breaker, quota and plan gating, receipt validation (no entry created), match ranking (no auto-confirm, anonymised), feedback/rule proposal/acceptance rate, tenant isolation.

## Not done / deferred
- Real Anthropic calls (needs the API key); prompt tuning and a labelled evaluation set.
- Creating a draft entry from an extracted receipt is part of the inbound channels (inbox) phase; OCR page quotas and admin cost dashboard (the data is in `ai_usage`).
- Suggestions are not auto-applied to imports yet (rules already are); "fine-tunes thresholds" from acceptance is not implemented, only measured.
