# Phase 17 — Admin pages

React/Inertia pages on the existing admin layout, one card each on the `/admin` hub (shown only when the user holds the permission and the module is on). Page routes live in each module's routes file, so a disabled module has no page.

| Page | URL | Permission | Module |
|---|---|---|---|
| Clients (list, detail with businesses/payments/audit/notes, tags, suspend/reactivate, extend trial, comp, change plan, limit overrides) | `/admin/clients` | `clients.accounts.view` (+ `.update`, `.moderate`, `.billing_override` for actions) | clients |
| Payments (list, detail timeline, verify, approve, reject, refund, void) | `/admin/payments` | `billing.payments.view` (+ `.approve`, `.refund`, `billing.invoices.manage`) | billing |
| Plans (create/edit, features and limits as toggles and number inputs) | `/admin/plans` | `billing.plans.manage` | billing |
| Analytics (KPIs, revenue chart, funnel, gateway table) | `/admin/analytics` | `analytics.sales.view` | analytics |
| Announcements | `/admin/announcements` | `announcements.items.manage` | announcements |
| Exchange rates (provider rates, overrides) | `/admin/fx-rates` | `insights.fx.manage` | insights |
| Accounting firms (list, detail, suspend/reactivate) | `/admin/firms` | `firms.firms.view` / `.manage` | firms |

Tests: `tests/Feature/AdminPagesTest.php` (each page renders for staff and is forbidden otherwise). `tsc --noEmit` and `npm run build` pass.

## Not done / limits
- **Checked in a browser** against a throwaway copy of the dev database (demo data plus one firm, three invoices, one announcement): all seven pages load their data and match the layout; the invoice detail, plan edit, client detail and suspend-confirm dialogs open; publishing an FX override works end to end. Not exercised: money-moving actions (approve, refund, comp), notes/tags and the limit overrides, and dark/light and mobile layouts.
- Cosmetic: invoices without a number show their id as the title; "Re-verify" is offered on manual invoices.
- Password-confirmation actions (comp, approve, refund) show a "reload and confirm your password" message on a 423, like the users page; no inline prompt.
- No coupon endpoints exist in the API, so no coupon UI. Plans cannot be deleted (retire instead).
- The firms API returns no plan, usage or branding, so the firm detail shows only owner, members, active clients, domain and status.
- Not built: pages for help-centre articles, support tickets and coach settings (their admin APIs exist).

## Plan rows on existing installs
The seeder only creates missing plans, so older databases lacked the inbox, bank-feed and firm features and limits. Migration `2026_12_18_100000_add_inbox_and_firm_plan_features.php` adds the missing keys (never changing an existing value). Plans in an old database may also lack the phase 9–13 features (recurring, reconciliation, rules, AI assist): edit them on the Plans page.
