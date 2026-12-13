# Frontend hand-off (endpoint ↔ screen map)

Source of truth for request/response shapes: `/api/documentation` (Swagger UI; hand-written `resources/openapi/openapi.yaml` merged with the route-generated `resources/openapi/saas.yaml`). Regenerate the generated half with `php artisan docs:openapi`; `--check` fails if it is stale.
Auth: Sanctum session cookie (SPA) or bearer token. Every business route is `/api/v1/businesses/{business-ulid}/…`; send `Accept: application/json`. Errors use `{message, code?, errors?}`; 402/403 `plan_*`/`feature_*` codes mean "show upgrade", 409 `revision_conflict` means "reload the entry".
Money is a decimal string in the business currency; dates are ISO-8601.
Typed client: not generated yet. Run `npx openapi-typescript <merged spec> -o resources/js/types/api.d.ts` once the frontend starts (the merged spec is served at the docs route).

## Screen → endpoints

| Screen | Endpoints |
|---|---|
| Sign-up / login / welcome | auth routes, `GET /me/context`, onboarding |
| Business switcher + Add New Business | `GET/POST /businesses`, `/business-taxonomy` |
| Cashbooks list + Add New Book | `…/books`, `/book-suggestions` |
| Book page (tiles, filters, search, Cash In/Out, entry drawer) | `…/entries`, `…/entries/summary`, contacts, categories, payment-modes, custom-fields, attachments |
| Add Bulk Entries / Import contacts | `…/imports` (upload → map → validate → commit → undo) |
| Recurring entries | `�/recurring` (+ `/upcoming`, pause/resume/run-now, occurrence approve/skip) |
| Bank reconciliation | `�/statements`, `�/reconciliations` (side-by-side payload, auto-match, matches, create-entry-from-line, variance, complete/reopen) |
| Cash-flow forecast / alerts bell | `�/insights/forecast?days=&account=`, `�/insights/forecast/accuracy`, `�/insights/alerts` (+ PATCH to dismiss/resolve, `POST �/alerts/scan`) |
| Exchange rate hint on multi-currency entries | `GET �/fx-rates?from=&to=&date=` |
| Rules, period lock | `…/rules` (+ preview/run, `rule-runs` undo), `PUT …/books/{b}/lock`, bulk `set_tax_code`/`add_tag` |
| FX overrides, unrealised gain/loss, consolidated forecast | `…/fx-overrides`, `…/insights/fx/unrealised`, `…/insights/forecast/consolidated` |
| AI suggestion chips, receipt scan, match assist | `…/ai/suggest-category`, `…/ai/extract-receipt`, `…/reconciliations/{r}/lines/{l}/ai-match`, `…/ai/suggestions/{id}/feedback`, `…/ai/usage` |
| Reports / Export Transactions | `…/reports/preview`, `POST …/reports`, signed download URL; `POST …/backup` for a full zip |
| Ask Coach | `…/coach/*` |
| Business Team | `…/members`, `…/invitations`, `…/roles` |
| Business Settings | `PATCH /businesses/{b}`, transfer ownership, delete |
| Subscription & Billing | `/billing/*` |
| What's New / Help / Support | `/whats-new`, `/public/help*`, `/support/tickets` |
| Admin console | `/admin/*` |

## Full endpoint index (generated)

### Admin - Audit Log

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/audit-log` |  |

### Admin - Elevation

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/elevations` |  |
| `POST` | `/api/v1/admin/elevations/{elevation}/revoke` |  |

### Admin - IP Allowlist

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/ip-allowlist` |  |
| `POST` | `/api/v1/admin/ip-allowlist` |  |
| `POST` | `/api/v1/admin/ip-allowlist/{entry}/restore` |  |
| `DELETE` | `/api/v1/admin/ip-allowlist/{entry}` |  |

### Admin - Roles & Permissions

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/permissions` |  |
| `GET` | `/api/v1/admin/roles` |  |
| `POST` | `/api/v1/admin/roles` |  |
| `POST` | `/api/v1/admin/roles/{role}/restore` |  |
| `DELETE` | `/api/v1/admin/roles/{role}` |  |
| `PATCH` | `/api/v1/admin/roles/{role}/permissions` |  |
| `PATCH` | `/api/v1/admin/users/{user}/permissions` |  |

### Admin - Users

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/profile/export` |  |
| `GET` | `/api/v1/admin/users` |  |
| `POST` | `/api/v1/admin/users` |  |
| `POST` | `/api/v1/admin/users/bulk-suspend` |  |
| `POST` | `/api/v1/admin/users/bulk-reactivate` |  |
| `POST` | `/api/v1/admin/users/bulk-delete` |  |
| `PATCH` | `/api/v1/admin/users/{user}` |  |
| `DELETE` | `/api/v1/admin/users/{user}` |  |
| `POST` | `/api/v1/admin/users/{user}/suspend` |  |
| `POST` | `/api/v1/admin/users/{user}/block` |  |
| `POST` | `/api/v1/admin/users/{user}/reactivate` |  |
| `POST` | `/api/v1/admin/users/{user}/reset-password` |  |
| `POST` | `/api/v1/admin/users/{user}/restore` |  |
| `PUT` | `/api/v1/admin/users/{user}/password` |  |
| `POST` | `/api/v1/admin/users/{user}/verify-email` |  |
| `POST` | `/api/v1/admin/users/{user}/sessions/revoke` |  |
| `DELETE` | `/api/v1/admin/users/{user}/two-factor` |  |
| `PATCH` | `/api/v1/admin/users/{user}/roles` |  |
| `POST` | `/api/v1/admin/users/{user}/elevate` |  |

### Auth

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/auth/register` |  |
| `POST` | `/api/v1/auth/login` |  |
| `POST` | `/api/v1/auth/logout` |  |
| `POST` | `/api/v1/auth/two-factor-challenge` |  |
| `POST` | `/api/v1/auth/forgot-password` |  |
| `POST` | `/api/v1/auth/reset-password` |  |
| `POST` | `/api/v1/auth/confirm-password` |  |
| `GET` | `/api/v1/auth/confirmed-password-status` |  |
| `POST` | `/api/v1/auth/email/verification-notification` |  |
| `GET` | `/api/v1/auth/email/verify/{id}/{hash}` |  |
| `POST` | `/api/v1/auth/magic-link` |  |
| `GET` | `/api/v1/auth/magic-link/{id}/{token}` |  |
| `GET` | `/api/v1/auth/{provider}/redirect` |  |
| `GET` | `/api/v1/auth/{provider}/callback` |  |
| `POST` | `/api/v1/auth/impersonate/{user}` |  |
| `POST` | `/api/v1/auth/impersonate/stop` |  |

### Dashboard

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/dashboard-stats` |  |

### Me

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/user` |  |

### Notifications

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/notifications` |  |
| `GET` | `/api/v1/notifications/unread-count` |  |
| `PATCH` | `/api/v1/notifications/read-all` |  |
| `PATCH` | `/api/v1/notifications/{notification}/read` |  |
| `DELETE` | `/api/v1/notifications/{notification}` |  |

### Passkeys

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/auth/passkeys/login/options` |  |
| `POST` | `/api/v1/auth/passkeys/login` |  |
| `GET` | `/api/v1/auth/passkeys/confirm/options` |  |
| `POST` | `/api/v1/auth/passkeys/confirm` |  |
| `GET` | `/api/v1/auth/passkeys/options` |  |
| `POST` | `/api/v1/auth/passkeys` |  |
| `DELETE` | `/api/v1/auth/passkeys/{passkey}` |  |

### Profile

| Method | Path | Module / permission |
|---|---|---|
| `PUT` | `/api/v1/profile` |  |
| `PUT` | `/api/v1/profile/password` |  |
| `POST` | `/api/v1/profile/avatar` |  |
| `DELETE` | `/api/v1/profile/avatar` |  |
| `POST` | `/api/v1/profile/device-tokens` |  |
| `DELETE` | `/api/v1/profile/device-tokens` |  |

### Sessions

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/sessions` |  |
| `POST` | `/api/v1/sessions/revoke-others` |  |
| `DELETE` | `/api/v1/sessions/{id}` |  |

### Settings

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/settings/public` |  |
| `GET` | `/api/v1/settings/system` |  |
| `PUT` | `/api/v1/settings/system` |  |
| `POST` | `/api/v1/settings/system/logo` |  |
| `DELETE` | `/api/v1/settings/system/logo` |  |
| `POST` | `/api/v1/settings/system/logo-dark` |  |
| `DELETE` | `/api/v1/settings/system/logo-dark` |  |
| `POST` | `/api/v1/settings/system/favicon` |  |
| `DELETE` | `/api/v1/settings/system/favicon` |  |
| `POST` | `/api/v1/settings/system/communications/{channel}/test` |  |
| `GET` | `/api/v1/settings/system/modules` |  |
| `PUT` | `/api/v1/settings/system/modules/{module}` |  |
| `GET` | `/api/v1/settings/system/layouts` |  |
| `PUT` | `/api/v1/settings/system/layouts` |  |

### Social Accounts

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/social-accounts` |  |
| `DELETE` | `/api/v1/social-accounts/{id}` |  |

### Terms of Service

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/terms/accept` |  |

### Two-Factor

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/auth/two-factor` |  |
| `DELETE` | `/api/v1/auth/two-factor` |  |
| `POST` | `/api/v1/auth/two-factor/confirm` |  |
| `GET` | `/api/v1/auth/two-factor/qr-code` |  |
| `GET` | `/api/v1/auth/two-factor/secret-key` |  |
| `GET` | `/api/v1/auth/two-factor/recovery-codes` |  |
| `POST` | `/api/v1/auth/two-factor/recovery-codes` |  |

### accounts

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/accounts` | books.view |
| `POST` | `/api/v1/businesses/{business}/accounts` | accounts.manage |
| `PATCH` | `/api/v1/businesses/{business}/accounts/{account}` | accounts.manage |
| `DELETE` | `/api/v1/businesses/{business}/accounts/{account}` | accounts.manage |
| `POST` | `/api/v1/businesses/{business}/accounts/{account}/archive` | accounts.manage |
| `GET` | `/api/v1/businesses/{business}/accounts/{account}/balance` | books.view |
| `POST` | `/api/v1/businesses/{business}/accounts/{account}/default` | accounts.manage |
| `POST` | `/api/v1/businesses/{business}/accounts/{account}/unarchive` | accounts.manage |

### admin-analytics

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/analytics/funnel` | analytics.sales.view |
| `GET` | `/api/v1/admin/analytics/gateways` | analytics.sales.view |
| `GET` | `/api/v1/admin/analytics/overview` | analytics.sales.view |
| `GET` | `/api/v1/admin/analytics/revenue` | analytics.sales.view |

### admin-announcements

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/announcements` | announcements.items.manage |
| `POST` | `/api/v1/admin/announcements` | announcements.items.manage |
| `PATCH` | `/api/v1/admin/announcements/{announcement}` | announcements.items.manage |
| `DELETE` | `/api/v1/admin/announcements/{announcement}` | announcements.items.manage |

### admin-billing

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/billing/payments` | billing.payments.view |
| `GET` | `/api/v1/admin/billing/payments/{invoice}` | billing.payments.view |
| `POST` | `/api/v1/admin/billing/payments/{invoice}/approve` | billing.payments.approve |
| `POST` | `/api/v1/admin/billing/payments/{invoice}/refund` | billing.payments.refund |
| `POST` | `/api/v1/admin/billing/payments/{invoice}/reject` | billing.payments.approve |
| `POST` | `/api/v1/admin/billing/payments/{invoice}/verify` | billing.payments.approve |
| `POST` | `/api/v1/admin/billing/payments/{invoice}/void` | billing.invoices.manage |
| `GET` | `/api/v1/admin/billing/plans` | billing.plans.manage |
| `POST` | `/api/v1/admin/billing/plans` | billing.plans.manage |
| `PATCH` | `/api/v1/admin/billing/plans/{plan}` | billing.plans.manage |

### admin-client-tags

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/client-tags` | clients.accounts.view |
| `POST` | `/api/v1/admin/client-tags` | clients.accounts.update |

### admin-clients

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/clients` | clients.accounts.view |
| `POST` | `/api/v1/admin/clients/bulk` | clients.accounts.view |
| `GET` | `/api/v1/admin/clients/{account}` | clients.accounts.view |
| `GET` | `/api/v1/admin/clients/{account}/audit` | clients.accounts.view |
| `POST` | `/api/v1/admin/clients/{account}/change-plan` | clients.accounts.billing_override |
| `POST` | `/api/v1/admin/clients/{account}/comp` | clients.accounts.billing_override |
| `POST` | `/api/v1/admin/clients/{account}/extend-trial` | clients.accounts.billing_override |
| `PUT` | `/api/v1/admin/clients/{account}/limits` | clients.accounts.billing_override |
| `GET` | `/api/v1/admin/clients/{account}/notes` | clients.accounts.view |
| `POST` | `/api/v1/admin/clients/{account}/notes` | clients.accounts.update |
| `DELETE` | `/api/v1/admin/clients/{account}/notes/{note}` | clients.accounts.update |
| `POST` | `/api/v1/admin/clients/{account}/reactivate` | clients.accounts.moderate |
| `POST` | `/api/v1/admin/clients/{account}/suspend` | clients.accounts.moderate |
| `PUT` | `/api/v1/admin/clients/{account}/tags` | clients.accounts.update |

### admin-content

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/content/changelog` | content.articles.manage |
| `POST` | `/api/v1/admin/content/changelog` | content.articles.manage |
| `PATCH` | `/api/v1/admin/content/changelog/{entry}` | content.articles.manage |
| `DELETE` | `/api/v1/admin/content/changelog/{entry}` | content.articles.manage |
| `GET` | `/api/v1/admin/content/help-articles` | content.articles.manage |
| `POST` | `/api/v1/admin/content/help-articles` | content.articles.manage |
| `PATCH` | `/api/v1/admin/content/help-articles/{article}` | content.articles.manage |
| `DELETE` | `/api/v1/admin/content/help-articles/{article}` | content.articles.manage |
| `GET` | `/api/v1/admin/content/help-categories` | content.articles.manage |
| `POST` | `/api/v1/admin/content/help-categories` | content.articles.manage |
| `PATCH` | `/api/v1/admin/content/help-categories/{category}` | content.articles.manage |
| `DELETE` | `/api/v1/admin/content/help-categories/{category}` | content.articles.manage |

### admin-fx-rates

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/fx-rates` | insights.fx.manage |
| `PUT` | `/api/v1/admin/fx-rates` | insights.fx.manage |
| `DELETE` | `/api/v1/admin/fx-rates/{rate}` | insights.fx.manage |

### admin-media

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/media` | media.library.view |
| `DELETE` | `/api/v1/admin/media/{attachment}` | media.attachments.delete |

### admin-role-options

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/role-options` |  |

### admin-support

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/support/tickets` | support.tickets.manage |
| `GET` | `/api/v1/admin/support/tickets/{ticket}` | support.tickets.manage |
| `PATCH` | `/api/v1/admin/support/tickets/{ticket}` | support.tickets.manage |
| `POST` | `/api/v1/admin/support/tickets/{ticket}/messages` | support.tickets.manage |

### admin-users

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/admin/users/{user}` | core.users.view |
| `GET` | `/api/v1/admin/users/{user}/export` | core.users.export |

### announcements

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/announcements/active` | announcements |

### audit

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/audit/verify` | team.manage |

### backup

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/businesses/{business}/backup` | reports |

### backups

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/backups` | backups.dashboard.view |
| `POST` | `/api/v1/backups/run` | backups.settings.manage |

### billing

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/billing/account` | billing |
| `GET` | `/api/v1/billing/gateways` | billing |
| `GET` | `/api/v1/billing/invoices` | billing |
| `POST` | `/api/v1/billing/invoices` | billing |
| `GET` | `/api/v1/billing/invoices/{invoice}` | billing |
| `POST` | `/api/v1/billing/invoices/{invoice}/checkout` | billing |
| `POST` | `/api/v1/billing/invoices/{invoice}/proof` | billing |
| `GET` | `/api/v1/billing/invoices/{invoice}/status` | billing |
| `GET` | `/api/v1/billing/plans` | billing |
| `GET` | `/api/v1/billing/public/plans` | billing |
| `POST` | `/api/v1/billing/webhooks/paystack` | billing |
| `POST` | `/api/v1/billing/webhooks/{gateway}/{invoice}` | billing |

### book-suggestions

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/book-suggestions` | books.view |

### books

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/books` | books.view |
| `POST` | `/api/v1/businesses/{business}/books` | books.manage |
| `GET` | `/api/v1/businesses/{business}/books/{book}` | books.view |
| `PATCH` | `/api/v1/businesses/{business}/books/{book}` | books.manage |
| `DELETE` | `/api/v1/businesses/{business}/books/{book}` | books.manage |
| `POST` | `/api/v1/businesses/{business}/books/{book}/archive` | books.manage |
| `POST` | `/api/v1/businesses/{business}/books/{book}/duplicate` | books.manage |
| `GET` | `/api/v1/businesses/{business}/books/{book}/entries` | books.view |
| `POST` | `/api/v1/businesses/{business}/books/{book}/entries` | entries.create |
| `POST` | `/api/v1/businesses/{business}/books/{book}/entries/bulk` | entries.create |
| `GET` | `/api/v1/businesses/{business}/books/{book}/entries/summary` | books.view |
| `GET` | `/api/v1/businesses/{business}/books/{book}/entries/{entry}` | books.view |
| `PATCH` | `/api/v1/businesses/{business}/books/{book}/entries/{entry}` | cashbooks |
| `DELETE` | `/api/v1/businesses/{business}/books/{book}/entries/{entry}` | cashbooks |
| `POST` | `/api/v1/businesses/{business}/books/{book}/entries/{entry}/restore` | cashbooks |
| `GET` | `/api/v1/businesses/{business}/books/{book}/entries/{entry}/revisions` | reports.view |
| `GET` | `/api/v1/businesses/{business}/books/{book}/members` | books.manage |
| `PUT` | `/api/v1/businesses/{business}/books/{book}/members` | books.manage |
| `POST` | `/api/v1/businesses/{business}/books/{book}/unarchive` | books.manage |

### business-taxonomy

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/business-taxonomy` | businesses |

### businesses

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses` | businesses |
| `POST` | `/api/v1/businesses` | businesses |
| `GET` | `/api/v1/businesses/{business}` | businesses |
| `PATCH` | `/api/v1/businesses/{business}` | business.update |
| `DELETE` | `/api/v1/businesses/{business}` | business.delete |

### categories

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/categories` | books.view |
| `POST` | `/api/v1/businesses/{business}/categories` | reference.manage |
| `PATCH` | `/api/v1/businesses/{business}/categories/{category}` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/categories/{category}` | reference.manage |
| `POST` | `/api/v1/businesses/{business}/categories/{category}/archive` | reference.manage |
| `POST` | `/api/v1/businesses/{business}/categories/{category}/unarchive` | reference.manage |

### contacts

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/contacts` | books.view |
| `POST` | `/api/v1/businesses/{business}/contacts` | contacts.create |
| `PATCH` | `/api/v1/businesses/{business}/contacts/{contact}` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/contacts/{contact}` | reference.manage |
| `GET` | `/api/v1/businesses/{business}/contacts/{contact}/summary` | totals.view |

### custom-fields

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/custom-fields` | books.view |
| `POST` | `/api/v1/businesses/{business}/custom-fields` | reference.manage |
| `PATCH` | `/api/v1/businesses/{business}/custom-fields/{field}` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/custom-fields/{field}` | reference.manage |

### fx-rates

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/fx-rates` | insights |

### health

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/health` | health.dashboard.view |

### imports

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/businesses/{business}/imports` | imports |
| `GET` | `/api/v1/businesses/{business}/imports/templates/{kind}` | imports |
| `GET` | `/api/v1/businesses/{business}/imports/{import}` | imports |
| `DELETE` | `/api/v1/businesses/{business}/imports/{import}` | imports |
| `POST` | `/api/v1/businesses/{business}/imports/{import}/commit` | imports |
| `GET` | `/api/v1/businesses/{business}/imports/{import}/errors` | imports |
| `PUT` | `/api/v1/businesses/{business}/imports/{import}/mapping` | imports |
| `POST` | `/api/v1/businesses/{business}/imports/{import}/validate` | imports |

### insights

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/insights/alerts` | insights |
| `POST` | `/api/v1/businesses/{business}/insights/alerts/scan` | insights |
| `PATCH` | `/api/v1/businesses/{business}/insights/alerts/{alert}` | insights |
| `GET` | `/api/v1/businesses/{business}/insights/forecast` | insights |
| `GET` | `/api/v1/businesses/{business}/insights/forecast/accuracy` | insights |

### invitations

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/invitations` | team.manage |
| `POST` | `/api/v1/businesses/{business}/invitations` | team.manage |
| `DELETE` | `/api/v1/businesses/{business}/invitations/{invitation}` | team.manage |
| `POST` | `/api/v1/businesses/{business}/invitations/{invitation}/resend` | team.manage |
| `POST` | `/api/v1/invitations/accept` | businesses |

### maintenance

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/maintenance` | maintenance.status.toggle |
| `POST` | `/api/v1/maintenance/down` | maintenance.status.toggle |
| `POST` | `/api/v1/maintenance/up` | maintenance.status.toggle |

### me

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/me/context` | businesses |
| `PUT` | `/api/v1/me/last-business` | businesses |
| `POST` | `/api/v1/me/onboarding/complete` | businesses |

### media

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/media` | media.attachments.upload |

### members

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/members` | team.manage |
| `PATCH` | `/api/v1/businesses/{business}/members/{member}` | team.manage |
| `DELETE` | `/api/v1/businesses/{business}/members/{member}` | team.manage |

### monitoring

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/monitoring` | monitoring.dashboard.view |
| `GET` | `/api/v1/monitoring/logs` | monitoring.dashboard.view |
| `POST` | `/api/v1/monitoring/logs/clear` | monitoring.settings.manage |

### payment-modes

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/payment-modes` | books.view |
| `POST` | `/api/v1/businesses/{business}/payment-modes` | reference.manage |
| `PUT` | `/api/v1/businesses/{business}/payment-modes/order` | reference.manage |
| `PATCH` | `/api/v1/businesses/{business}/payment-modes/{mode}` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/payment-modes/{mode}` | reference.manage |
| `POST` | `/api/v1/businesses/{business}/payment-modes/{mode}/archive` | reference.manage |
| `POST` | `/api/v1/businesses/{business}/payment-modes/{mode}/unarchive` | reference.manage |

### public

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/public/help` | content |
| `GET` | `/api/v1/public/help/search` | content |
| `GET` | `/api/v1/public/help/{slug}` | content |

### queues

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/queues` | queue-monitoring.dashboard.view |

### reconciliations

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/reconciliations` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations` | reconciliation |
| `GET` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/auto-match` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/complete` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/create-entry-from-line` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/lines/{line}/ignore` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/lines/{line}/unignore` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/matches` | reconciliation |
| `DELETE` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/matches/{match}` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/matches/{match}/confirm` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/matches/{match}/reject` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/reopen` | reconciliation |
| `GET` | `/api/v1/businesses/{business}/reconciliations/{reconciliation}/variance` | reconciliation |

### recurring

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/recurring` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring` | recurring |
| `GET` | `/api/v1/businesses/{business}/recurring/upcoming` | recurring |
| `GET` | `/api/v1/businesses/{business}/recurring/{rule}` | recurring |
| `PATCH` | `/api/v1/businesses/{business}/recurring/{rule}` | recurring |
| `DELETE` | `/api/v1/businesses/{business}/recurring/{rule}` | recurring |
| `GET` | `/api/v1/businesses/{business}/recurring/{rule}/occurrences` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring/{rule}/occurrences/{occurrence}/approve` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring/{rule}/occurrences/{occurrence}/skip` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring/{rule}/pause` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring/{rule}/resume` | recurring |
| `POST` | `/api/v1/businesses/{business}/recurring/{rule}/run-now` | recurring |

### reports

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/reports` | reports |
| `POST` | `/api/v1/businesses/{business}/reports` | reports |
| `GET` | `/api/v1/businesses/{business}/reports/preview` | reports |
| `GET` | `/api/v1/businesses/{business}/reports/{report}` | reports |
| `GET` | `/api/v1/reports/{report}/download` | reports |

### roles

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/roles` | businesses |

### scheduled-tasks

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/scheduled-tasks` | schedule-monitoring.dashboard.view |
| `POST` | `/api/v1/scheduled-tasks/{task}/run` | schedule-monitoring.settings.manage |

### statements

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/statements` | reconciliation |
| `POST` | `/api/v1/businesses/{business}/statements` | reconciliation |
| `GET` | `/api/v1/businesses/{business}/statements/{statement}` | reconciliation |
| `DELETE` | `/api/v1/businesses/{business}/statements/{statement}` | reconciliation |

### support

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/support/tickets` | support |
| `POST` | `/api/v1/support/tickets` | support |
| `GET` | `/api/v1/support/tickets/{ticket}` | support |
| `POST` | `/api/v1/support/tickets/{ticket}/messages` | support |

### tags

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/tags` | books.view |
| `POST` | `/api/v1/businesses/{business}/tags` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/tags/{tag}` | reference.manage |

### tax-codes

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/tax-codes` | books.view |
| `POST` | `/api/v1/businesses/{business}/tax-codes` | reference.manage |
| `PATCH` | `/api/v1/businesses/{business}/tax-codes/{taxCode}` | reference.manage |
| `DELETE` | `/api/v1/businesses/{business}/tax-codes/{taxCode}` | reference.manage |

### transfer-ownership

| Method | Path | Module / permission |
|---|---|---|
| `POST` | `/api/v1/businesses/{business}/transfer-ownership` | business.transfer |

### transfers

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/businesses/{business}/transfers` | books.view |
| `POST` | `/api/v1/businesses/{business}/transfers` | transfers.create |
| `PUT` | `/api/v1/businesses/{business}/transfers/{transfer}` | transfers.create |
| `DELETE` | `/api/v1/businesses/{business}/transfers/{transfer}` | transfers.create |

### whats-new

| Method | Path | Module / permission |
|---|---|---|
| `GET` | `/api/v1/whats-new` | content |
| `POST` | `/api/v1/whats-new/read` | content |
