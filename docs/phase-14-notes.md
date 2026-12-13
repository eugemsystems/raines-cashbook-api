# Phase 14 — Inbound channels

Plan §21.2. Module `inbox`; plan features `inbox`, `bank_feeds`; limit `inbox.items_per_month` (the seeder does not change existing plan rows). Nothing arriving by a channel is posted to the ledger until a person accepts it, unless the business turns on auto-accept (confidence threshold).

## Endpoints
Business routes under `/businesses/{b}/inbox/…` (capability `entries.create`; settings and bank connections need `reconcile`/admin):
- `GET inbox` (filter `status`), `GET inbox/{id}`, `GET inbox/{id}/file`, `POST inbox/upload` (multipart `file`), `PATCH inbox/{id}` (edit extracted fields), `POST inbox/{id}/accept` (creates an entry, source `inbox`, rules run with trigger `inbox`), `POST inbox/{id}/reject`.
- `GET|PATCH inbox/settings`, `POST inbox/settings/rotate-address` (new secret address; the old one stops working).
- `bank-connections` CRUD + manual sync (feature `bank_feeds`).

Public webhooks (no auth, signature checked, exempt from maintenance mode): `POST /api/v1/webhooks/inbound-email` (HMAC-SHA256 of the body in `X-Inbound-Signature`, secret `INBOX_EMAIL_SECRET`), `GET|POST /api/v1/webhooks/whatsapp` (Meta verify handshake with `WHATSAPP_VERIFY_TOKEN`; POST checked with `X-Hub-Signature-256` and `WHATSAPP_APP_SECRET`).

## Behaviour
- Email address is `<token>@<INBOX_EMAIL_DOMAIN>`; sender must be a team member (or on the allowed-senders list). WhatsApp sender is matched to a team member's phone number. Anyone else is dropped silently.
- Items are de-duplicated on `external_id` (message id) per business. Attachments are stored on the `local` disk under `inbox/{business}/{item}`.
- Reading uses the phase 13 `ReceiptExtractor`; if the reader fails the item still arrives as `needs_review` with a note and no extracted data, so the person can type it in.
- Bank feeds: `BankFeedProvider` interface + `bank-feeds:sync` (hourly). No provider is configured (`config/bank_feeds.php` providers is empty); tested with a fake provider. Synced lines go into a reconciliation statement (phase 9), never straight into the ledger.

## Tests
`tests/Feature/Phase14/InboxTest.php` (9): email intake, signature checks, accept/reject, auto-accept, reader failure, WhatsApp, tenant isolation, bank feed sync.

## Not done / deferred
- Real bank-feed provider and real WhatsApp/email-provider traffic (all tested with fakes). Env: `INBOX_EMAIL_DOMAIN`, `INBOX_EMAIL_SECRET`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_TOKEN`.
- Inbox attachments are not copied to the media library; no virus scan.
