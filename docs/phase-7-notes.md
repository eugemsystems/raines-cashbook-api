# Phase 7: Coach, content, support

Plan reference: `docs/SAAS-BACKEND-PLAN.md` §10, §11. Modules: `content`, `support` (on by default), `coach` (beta, **off by default**; `COACH_DEFAULT_ENABLED`, phpunit turns it on).

## Content (`content`)
- Public, no sign-in, throttled: `GET /api/v1/public/help` (categories with published articles), `GET /public/help/{slug}`, `GET /public/help/search?q=` (title matches first; plain `LIKE` with wildcards escaped, drafts never returned).
- `GET /api/v1/whats-new` (auth) returns published changelog entries with a per-entry `unread` flag and `meta.unread`; `POST /whats-new/read` marks all read.
- Staff CRUD under `/api/v1/admin/content/{help-categories,help-articles,changelog}`, permission `content.articles.manage` (given to the `support` role), audited.
- `HelpContentSeeder` (in `DatabaseSeeder`, idempotent, never overwrites edits): the ten reference categories with a starter article each, including "How do I import entries in bulk?".

## Support (`support`)
- Customer: `POST/GET /api/v1/support/tickets`, `GET {ticket}`, `POST {ticket}/messages`. Own tickets only; an optional `business_id` must be one they belong to; replying reopens a ticket; closed tickets refuse replies. Works on an expired plan.
- Staff inbox `/api/v1/admin/support/tickets` (permission `support.tickets.manage`, `support` role): list with status/priority/assigned filters (high priority first), read, reply, **internal notes** (never shown to the customer), assign (only to staff who can handle tickets), set status and priority. A staff reply sets the ticket to `pending` and assigns the replier if unassigned.

## Coach (`coach`)
- Endpoints under `/api/v1/businesses/{b}/coach`: `suggestions` (the five chips plus `enabled`, `monthly_limit`, `used`), `conversations` list/create (optional `book_id`)/show/delete, `conversations/{c}/messages` (POST `{message}`), `settings` (PATCH `{enabled}`, needs `business.update`). Needs the `coach.use` capability (owner/admin/accountant roles; employees refused). Staff: `GET /api/v1/admin/coach/usage?month=` (`coach.usage.view`).
- The answer is returned **synchronously** as `{user, assistant}` messages; assistant `content` is a list of blocks: `text` or `chart` (validated spec: `pie|bar|line`, labels, numeric series; HTML stripped).
- **Model and key:** Anthropic Messages API with tool use (`AnthropicCoachModel`, behind the `CoachModel` interface). Settings > Coach: `coach.api_key` (secret, never read back, config `services.anthropic.api_key`) and `coach.model` (default `claude-sonnet-5-5` in `config/coach.php`). Provider failures become a generic `coach_unavailable` error (no provider text or key leaks) and are not charged.
- **Tools** (`CoachTools`, read-only, tenant-scoped, built on `ReportBuilder`/`EntryQuery`/`LedgerSummaryService`): `list_books`, `get_summary`, `breakdown_by` (category, contact, payment_mode, day, month), `compare_periods`, `top_entries`, `search_entries`, `help_article_search`, `render_chart`. No SQL, no write tools, no business parameter anywhere: the business and the books the user may see are fixed server-side; a tool `book_id` can only narrow to a visible book. Totals match the book header (transfers excluded).
- **Prompt-injection hardening:** the system prompt tells the model that tool text is user data to ignore; every tool result carries a note to that effect; remarks/names are stripped of control characters and cut to 200 chars; results over 12 000 chars are refused (the model is told to narrow); history sent back is plain text only (no tool data carried forward); at most 6 tool rounds, 1 500 output tokens, 1 000-char questions.
- **Quota and metering:** `coach.messages_per_month` per plan (overrides apply, 0 = none) via `EntitlementService`; `coach_usage` counts messages and tokens per business per month; throttle `coach` (20/min); per-business off switch; audit event `coach.asked` (tool names and tokens, not content).

## Tests
`tests/Feature/Phase7/ContentSupportTest.php` (8) and `CoachTest.php` (18): help/changelog APIs and permissions, ticket isolation and the inbox flow, Coach answers (summary, compare, breakdowns, top/search, help, chart), malicious-remark and cross-tenant attempts, caps, iteration limit, private conversations, quota and metering, switches, provider errors, request shape, admin usage. The model is a scripted fake; no network.

## Deferred / not verified
- **Not run against the real Anthropic API** (no key here): request/response shape is covered by a faked HTTP test only. The five suggestion prompts are verified against scripted tool use on seeded data, not by a live model's judgement.
- Streaming (SSE) answers; the call is synchronous and can take tens of seconds. A queued + poll variant is the next step if that hurts.
- Notifications (ticket replies, report ready, etc.), ticket attachments, canned replies, the "impersonate read-only" shortcut, the third-party chat widget snippet setting.
- Help search is `LIKE`, not PostgreSQL full-text; no `search_vector`.
- `coach:reset-usage` is unnecessary (usage is keyed by month); Coach cost-anomaly alerts not built.
- OpenAPI not updated; frontend not built.
