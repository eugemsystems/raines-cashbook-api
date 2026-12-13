# Phase 15 — Firms (white-label accounting portals) and firm billing

Plan §21.8. Module `firms`; plan features `firms`, `white_label`, `custom_domain`; limits `firm.clients.max`, `firm.members.max` (Pro plan and trial; the seeder does not change existing plan rows). Admin permissions `firms.firms.view`, `firms.firms.manage`.

## Model
`firms` (own billing account), `firm_members` (owner, manager, accountant, bookkeeper), `firm_clients` (link to a business: invited → active → revoked, `granted_role`, `billing_mode` client_pays|firm_pays).

## Flow
1. A firm creates itself (`POST /firms`, needs plan feature) and adds staff.
2. The firm creates a client invite (`POST /firms/{f}/client-invites`, optional `billing_mode`): a 14-day one-time code.
3. The business's **Primary Admin** accepts (`POST /businesses/{b}/firm-links/accept`). Audited (`firm.link.accepted`).
4. From then on firm staff get the granted role in that business through `BusinessAccess::membership()`: a synthetic, never-saved membership. The firm is never a team member, cannot reach billing/team, and loses access the moment the Primary Admin revokes (`DELETE /businesses/{b}/firm-links/{id}`) or platform staff suspend the firm. Each firm session is audited (`firm.access`, once an hour per user and business).
5. `firm_pays`: `EntitlementService::accountFor($business)` returns the firm's account, so the client's usage counts against the firm's plan.

## Other endpoints
Firm dashboard with client health, apply-a-rule-to-many-clients (skips clients without the category), `GET /brand?host=` (public: branding for `<slug>.<FIRMS_BASE_DOMAIN>` or a verified custom domain), custom-domain TXT verification (`firms:verify-domains`, hourly), admin list/detail/suspend under `/admin/firms`.

## Tests
`tests/Feature/Phase15/FirmsTest.php` (9 + plan-gate): creation and reserved slugs, accept/revoke, Primary-Admin-only and one-time codes, isolation between firms, accountant-level work (no billing/team), cross-client rule, firm-pays, brand by host, admin suspend.

## Not done / deferred
- Real DNS verification and TLS for custom domains (the verifier is an interface; DNS lookup only). Provisioning certificates is an ops task.
- `GET /me/context` does not yet list firm-granted businesses separately; invoices to the firm for firm-paid clients are not itemised per client.
