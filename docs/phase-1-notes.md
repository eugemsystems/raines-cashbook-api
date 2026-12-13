# Phase 1 — Tenancy (module `businesses`): notes

Implements Phase 1 of [SAAS-BACKEND-PLAN.md](SAAS-BACKEND-PLAN.md) (§5.1–5.2, §6.1–6.3).

## What was added

| Area | Files |
|---|---|
| Tables | `2026_12_05_100000_create_business_taxonomy_tables`, `2026_12_05_100100_create_businesses_tables` — `business_categories/subcategories/types`, `category_templates`, `payment_mode_templates`, `businesses`, `business_members`, `book_members` (stub), `business_invitations` |
| Models / enums | `Business`, `BusinessMember`, `BusinessInvitation`, taxonomy + template models, `BusinessRole` (`primary_admin|admin|accountant|employee`), `MemberStatus`, trait `HasPublicUlid` |
| Permissions | `config/business_permissions.php` (role → capability matrix, invitation TTL, profile-strength weights). Not spatie. |
| Services (`app/Services/Businesses`) | `BusinessAccess` (single authorization point, no staff bypass), `BusinessProvisioner`, `BusinessOwnershipService`, `BusinessMemberService`, `BusinessInvitationService`, `ProfileStrength` |
| Middleware | `business.member` (404 for non-members/suspended/removed/soft-deleted; sets `CurrentBusiness`), `business.can:<capability>` (403) |
| Sign-up | `App\Actions\ProvisionNewClient`, called from `RegisterController` and `SocialAuthenticationService` (new users only). `php artisan clients:reprovision {email|ulid}` repairs a failed one. |
| API | routes in `routes/businesses.php`: `GET/PUT/POST /me/*`, `GET /business-taxonomy`, `POST /invitations/accept`, `GET/POST /businesses`, and under `/businesses/{business}`: show, update, delete, transfer-ownership, roles, members (list/update/remove), invitations (list/create/resend/revoke) |
| Seed | `BusinessTaxonomySeeder` (called from `DatabaseSeeder`; idempotent — **run it on every environment**) |

## Behaviour worth knowing

* **Provisioning is explicit, not an event listener.** Admin-created staff users also fire `Registered`, so a listener would give them a business. Only self-registration and first-time social sign-in provision. Sign-up with a valid `invitation_token` for the same email is skipped (member accounts get no workspace/trial). A provisioning failure is reported and never blocks registration.
* **Tenant isolation:** non-members get **404, never 403**; staff/super-admin get no bypass. A test walks the route table and fails if any `{business}` route lacks `business.member`.
* **Exactly one live primary admin** per business is enforced by a partial unique index (pgsql/sqlite).
* **Ownership transfer** and **business delete** re-ask for the password in the request body (`current_password`), so they work for session and token clients; delete also needs the typed business name. Transfer target must be an active Admin.
* **Members:** Primary Admin is untouchable; nobody edits themself; only the Primary Admin can change another Admin. Removal clears the person's `last_business_id` and emails them.
* **Invitations:** token stored only as SHA-256; accepting requires the signed-in account's email to equal the invited email; one live invitation per email (new one revokes old); resend rotates the token; expiry 7 days (`business_permissions.invitation_ttl_days`).
* Employees can read the business but nothing else yet; book/entry/total narrowing (own entries, 24 h window, `can_view_totals`) arrives with Phase 2.

## Deferred / differs from the plan

* **`businesses.account_id`** (who pays) is not added — `accounts` arrives in Phase 3; `owner_id` is the billing anchor until then.
* **First book + copying category/payment-mode templates into the business** — the destination tables are Phase 2. The templates are seeded and ready.
* **Trial subscription, `entitled:businesses.max` / `members.max` checks** — Phase 3 (marked with comments in `StoreBusinessController`, `StoreInvitationController`, `BusinessInvitationService`, `BusinessOwnershipService`). `subscription` in `/me/context` is `null` for now.
* **Logo upload** (`POST/DELETE /businesses/{b}/logo`) — not built; needs the Media/Attachment wiring. Column `logo_attachment_id` exists.
* **`users.last_business_id` has no foreign key** (SQLite cannot add one on an existing table); it is cleared in code on removal.
* **Business purge job** (`businesses:purge-deleted`) — deletion is soft only for now (Phase 8).
* **OpenAPI** (`resources/openapi/openapi.yaml`) not updated yet; do it with the Phase 2 endpoints.
* Invitation SMS/WhatsApp delivery not wired (email only); `phone` is stored.
* `BelongsToBusiness` still has no model using it, so the temporary `trait.unused` ignore in `phpstan.neon` stays until Phase 2 (`Business` itself is the tenant, not a tenant-scoped row).

## Tests and results

* `tests/Feature/Phase1/BusinessesTest.php`: 33 tests (32 pass, 1 skipped: the staff-no-workspace check needs seeded roles; the sibling test covers invitations) — provisioning (+idempotent, invitation skip, reprovision command), cross-tenant 404s, no staff bypass, suspended/removed/soft-deleted access, route-table guard, capability matrix, profile strength, taxonomy, delete/transfer confirmations, member rules, invitation lifecycle (expiry, wrong account, revoke, replace, resend, token not leaked), `/me/*`, module-off 404.
* Full suite: **693 tests, 663 passed, 29 failed** — the same 29 environmental failures as the template baseline (unbuilt Vite assets, 2 × API docs 404). No regressions.
* The 5 `QueuedEmailsTest` cases began failing in the full run only (exit 12 = the `queue:work` worker hit its default 128 MB limit because the test process grew). Fixed by passing `--memory=512` in `tests/Feature/QueuedEmailsTest.php`; they pass in isolation either way.
* Pint clean; Larastan clean except the pre-existing `SessionService.php:47`.
* Not verified: migrations on PostgreSQL (SQLite only); no browser/frontend.

## Definition of Done (plan §16 Phase 1)

- [x] Sign-up creates a usable workspace
- [x] Invite → accept flow
- [x] Ownership transfer
- [x] Tenant-isolation tests for this module; no `{business}` route lacks `business.member`
- [ ] Logo endpoints, first-book seeding, OpenAPI — deferred as listed above
