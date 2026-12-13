# Phase 11 — Rules engine, bulk-edit extensions, period lock

Covers plan §21.3. Module `rules`; plan feature `rules` and limit `rules.max` (50 on business plan; the seeder does not change existing plan rows).

## Entry rules
- Table `entry_rules`: conditions (all must match) + actions + `apply_on` (`create`, `import`, `statement`, `recurring`), `priority` (lower first), `stop_on_match`, optional `book_id` scope, `match_count`.
- Conditions: `remarks` contains / starts_with / equals (case-insensitive), `contact` is, `account` is, `type` is `in|out`, `amount` between `{min,max}` (minor units) / equals. A rule with no conditions never matches.
- Actions: `set_category`, `set_contact`, `set_payment_mode`, `set_tax_code`, `add_tag`.
- `RuleEngine` never writes the ledger. `EntryService::create` calls `fillCreate()` first, so rules **only fill fields the caller left empty** (manual/API = `create`, plus `import`, `statement`, `recurring`; transfers and duplicates are skipped). Per field the first matching rule by priority wins; tags are added together. An action that no longer fits (archived or wrong-direction category, inactive tax code...) is skipped instead of failing the entry.
- API (`rules.manage` = owner/admin): `GET|POST /rules`, `GET|PATCH|DELETE /rules/{id}`, `POST /rules/{id}/preview` (count + sample), `POST /rules/{id}/run` (`overwrite` optional), `GET /rule-runs`, `POST /rule-runs/{id}/undo`. Runs keep the previous values; entries that are reconciled, in a locked period or changed since are left alone on apply and undo. Audited.
- Matcher stage: unmatched lines in `GET /reconciliation/{id}` carry `rule_suggestion` (rule id + category/contact/payment mode/tax/tags) when a `statement` rule matches; entries created from a line already get the same fill through `source = statement`.

## Bulk edit
`POST …/books/{book}/entries/bulk` gained `set_tax_code` (gross amount kept, tax split recomputed) and `add_tag` (`tag_id`).

## Period lock
`books.locked_until` (date, business timezone). `PUT /books/{id}/lock {locked_until: "YYYY-MM-DD"|null}` (`books.manage`, must not be in the future, audited). On or before that date entries cannot be created, edited, moved, copied into, deleted, restored, nor can transfer legs be added/removed: `422 period_locked`. Book payload shows `locked_until`.

## Tests
`tests/Feature/Phase11/RulesTest.php` (10): create-time fill and no override, amount/type/contact + tags, priority, stale action skipped, triggers, validation/capability/tenant isolation, preview/apply/undo, bulk tax+tag, period lock (create/update/redate/delete/API/unlock), statement-line suggestion.

## Not done / deferred
- Regex and "any of" conditions; per-business first-match vs all-match switch (per-rule `stop_on_match` instead).
- Rules are not applied to the Coach/AI categoriser yet (phase 13).
- Run-on-existing is capped at 5 000 newest entries per run.
