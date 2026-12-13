<?php

use App\Modules\Ai\AiServiceProvider;
use App\Modules\Backups\BackupsServiceProvider;
use App\Modules\Businesses\BusinessesServiceProvider;
use App\Modules\Cashbooks\CashbooksServiceProvider;
use App\Modules\Coach\CoachServiceProvider;
use App\Modules\Content\ContentServiceProvider;
use App\Modules\Health\HealthServiceProvider;
use App\Modules\Imports\ImportsServiceProvider;
use App\Modules\Inbox\InboxServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Insights\InsightsServiceProvider;
use App\Modules\Maintenance\MaintenanceServiceProvider;
use App\Modules\Media\MediaServiceProvider;
use App\Modules\Monitoring\MonitoringServiceProvider;
use App\Modules\Notes\NotesServiceProvider;
use App\Modules\QueueMonitoring\QueueMonitoringServiceProvider;
use App\Modules\Reconciliation\ReconciliationServiceProvider;
use App\Modules\Recurring\RecurringServiceProvider;
use App\Modules\Reports\ReportsServiceProvider;
use App\Modules\Rules\RulesServiceProvider;
use App\Modules\ScheduleMonitoring\ScheduleMonitoringServiceProvider;
use App\Modules\Support\SupportServiceProvider;
use App\Modules\Todos\TodosServiceProvider;

/*
|--------------------------------------------------------------------------
| Module Registry
|--------------------------------------------------------------------------
|
| Everything the kit ships is the always-on `core` module. Anything built on
| top of the kit registers here as its own module, and an admin can then turn
| it on or off from Settings → Modules without touching any other module.
|
| A module entry supports:
|
|   label, description   Shown on the Modules settings page.
|   provider             (optional) A service provider class. It is only
|                        registered while the module is enabled — so its
|                        routes, listeners, bindings and scheduled tasks
|                        simply don't exist when the module is off.
|   permissions          (optional) Permission groups, exactly like
|                        config/permissions.php but every key MUST start with
|                        `<module>.` (e.g. `billing.invoices.view`). They are
|                        always seeded, so role assignments survive a toggle
|                        off/on, but while the module is disabled they are
|                        hidden from the admin UI and denied by Gate::before —
|                        even for super-admin.
|   default_enabled      (optional, default true) State until an admin
|                        changes it. `core` ignores this and is never off.
|   always_on            (optional) Cannot be disabled. Only `core` sets this.
|
| Example:
|
|   'billing' => [
|       'label' => 'Billing',
|       'description' => 'Invoices and subscriptions.',
|       'provider' => \App\Modules\Billing\BillingServiceProvider::class,
|       'default_enabled' => false,
|       'permissions' => [
|           'Billing' => [
|               'billing.invoices.view' => 'View invoices',
|               'billing.invoices.manage' => 'Create and edit invoices',
|           ],
|       ],
|   ],
|
| Guard a module's own routes with the `module:billing` middleware so they
| 404 while it is off.
|
*/

return [

    'modules' => [

        'core' => [
            'label' => 'Core',
            'description' => 'Users, roles & permissions, settings, notifications, audit log and everything else the kit ships with. Always on.',
            'always_on' => true,
        ],

        'businesses' => [
            'label' => 'Businesses & team',
            'description' => 'Client workspaces (businesses), team members, invitations and roles.',
            'provider' => BusinessesServiceProvider::class,
            'permissions' => [
                'Businesses' => [
                    'businesses.setup.create' => 'Set up (create) a new business',
                ],
                // A role holding any of these can be given to the members of a business (invitations, team page);
                // what ticks here is exactly what that member may do inside the business.
                'Business team roles: what a member may do' => [
                    'businesses.member.business_view' => 'See the business and its details',
                    'businesses.member.business_update' => 'Change business settings',
                    'businesses.member.business_delete' => 'Delete the business',
                    'businesses.member.business_transfer' => 'Transfer ownership',
                    'businesses.member.business_billing' => 'Billing owner',
                    'businesses.member.team_manage' => 'Invite, change and remove team members',
                    'businesses.member.books_view' => 'See cashbooks, contacts, categories and accounts',
                    'businesses.member.books_manage' => 'Create, edit and archive cashbooks',
                    'businesses.member.accounts_manage' => 'Manage money accounts',
                    'businesses.member.transfers_create' => 'Move money between accounts',
                    'businesses.member.reference_manage' => 'Manage categories, tags, products and settings lists',
                    'businesses.member.contacts_create' => 'Add contacts',
                    'businesses.member.entries_create' => 'Add entries (cash in / out, invoices, quick entry)',
                    'businesses.member.entries_update_any' => "Edit anyone's entries",
                    'businesses.member.entries_update_own' => 'Edit own entries (inside the edit window)',
                    'businesses.member.entries_delete_any' => 'Delete any entry',
                    'businesses.member.entries_delete_own' => 'Delete own entries (inside the edit window)',
                    'businesses.member.totals_view' => 'See balances, totals, invoices, credit, stock and budgets',
                    'businesses.member.reports_view' => 'See reports',
                    'businesses.member.data_export' => 'Download reports and exports',
                    'businesses.member.data_import' => 'Import from files',
                    'businesses.member.coach_use' => 'Use Ask AI',
                    'businesses.member.reconcile' => 'Match bank statements',
                    'businesses.member.rules_manage' => 'Manage auto-fill rules',
                    'businesses.member.operations_manage' => 'Run daily operations (cash-up, repeating entries, sales, inbox)',
                    'businesses.member.expenses_field' => 'Record money spent in the field (own or company money)',
                    'businesses.member.expenses_reimburse' => 'Pay field staff back their own money',
                    'businesses.member.collections_request' => 'Ask for cash to be handed out against a one-time code',
                    'businesses.member.collections_issue' => 'Check the code and hand the cash over',
                    'businesses.member.books_scoped' => 'Only see the cashbooks assigned to them',
                    'businesses.member.payments_review' => 'Check shop payments and post them to a cashbook',
                    'businesses.member.records_delete' => 'Delete records (invoices, payments, stock moves)',
                ],
            ],
        ],

        'cashbooks' => [
            'label' => 'Cashbooks',
            'description' => 'Books, money accounts, contacts, categories, tax codes and the cash-in / cash-out ledger.',
            'provider' => CashbooksServiceProvider::class,
            'permissions' => [
                'Cashbooks' => [
                    'cashbooks.admin.view' => 'View every business\'s cashbooks and entries in the admin',
                    'cashbooks.admin.manage' => 'Amend any business\'s cashbooks and entries in the admin',
                ],
            ],
        ],

        'reports' => [
            'label' => 'Reports & exports',
            'description' => 'PDF, Excel and CSV reports of the ledger: all entries and day, contact, category and payment-mode summaries.',
            'provider' => ReportsServiceProvider::class,
        ],

        'imports' => [
            'label' => 'Bulk import',
            'description' => 'Import entries and contacts from CSV or Excel with column mapping, validation, duplicate checks and undo.',
            'provider' => ImportsServiceProvider::class,
        ],

        'content' => [
            'label' => 'Help & What\'s new',
            'description' => 'Public help centre articles and the What\'s new changelog, managed by staff.',
            'provider' => ContentServiceProvider::class,
            'permissions' => [
                'Content' => [
                    'content.articles.manage' => 'Write and publish help articles and changelog entries',
                ],
            ],
        ],

        'support' => [
            'label' => 'Support tickets',
            'description' => 'Customers contact support from the app; staff answer from an inbox with assignment and status.',
            'provider' => SupportServiceProvider::class,
            'permissions' => [
                'Support' => [
                    'support.tickets.manage' => 'Read, answer, assign and close support tickets',
                ],
            ],
        ],

        'coach' => [
            'label' => 'Ask AI (beta)',
            'description' => 'AI assistant that answers questions and draws charts from one business\'s books. Customers only see it once an AI key is set (ANTHROPIC_API_KEY or GEMINI_API_KEY in .env, or Cashbook > AI setup).',
            'provider' => CoachServiceProvider::class,
            'default_enabled' => (bool) env('COACH_DEFAULT_ENABLED', true),
            'permissions' => [
                'AI' => [
                    'coach.settings.manage' => 'Set the AI API keys and model',
                    'coach.usage.view' => 'See AI usage per business',
                ],
            ],
        ],

        'recurring' => [
            'label' => 'Recurring entries',
            'description' => 'Rules that post entries or transfers on a schedule (rent, salaries, subscriptions), with approval and catch-up options.',
            'provider' => RecurringServiceProvider::class,
        ],

        'reconciliation' => [
            'label' => 'Bank reconciliation',
            'description' => 'Upload bank statements, match them to cashbook entries and lock reconciled entries once the variance is zero.',
            'provider' => ReconciliationServiceProvider::class,
        ],

        'insights' => [
            'label' => 'Insights',
            'description' => 'Cash-flow forecast, anomaly alerts and exchange rates (provider feed and admin overrides).',
            'provider' => InsightsServiceProvider::class,
            'permissions' => [
                'Insights' => [
                    'insights.fx.manage' => 'Publish and override exchange rates',
                ],
            ],
        ],

        'rules' => [
            'label' => 'Entry rules',
            'description' => 'Auto-fill category, contact, payment mode, tax and tags from remarks, amount, account or contact; apply to existing entries with undo.',
            'provider' => RulesServiceProvider::class,
        ],

        'ai-assist' => [
            'label' => 'AI assist',
            'description' => 'Suggested categories, receipt reading and match help for bank reconciliation. Suggestions only; nothing is posted without a person.',
            'provider' => AiServiceProvider::class,
        ],

        'inbox' => [
            'label' => 'Inbound channels',
            'description' => 'Receive receipts and invoices by email, WhatsApp or upload, read them with AI, and sync bank feeds. Nothing is posted without review unless auto-accept is on.',
            'provider' => InboxServiceProvider::class,
        ],

        'payments' => [
            'label' => 'Shop payments',
            'description' => 'Money the Raines shop reports (order payments, layby instalments, refunds) waits here for an accountant to check, flag and post to a cashbook.',
            'provider' => PaymentsServiceProvider::class,
        ],

        'notes' => [
            'label' => 'Notes',
            'description' => 'Personal sticky notes, draggable and optionally pinned to float on screen.',
            'provider' => NotesServiceProvider::class,
            // Template demo module — not part of the product, so off unless an
            // environment opts in (phpunit.xml does, to keep the kit's own tests valid).
            'default_enabled' => (bool) env('MODULE_NOTES_DEFAULT_ENABLED', false),
        ],

        'todos' => [
            'label' => 'Todos',
            'description' => 'To-do lists with categories, priorities, favorites and assignment to other users.',
            'provider' => TodosServiceProvider::class,
            // Template demo module — see `notes` above.
            'default_enabled' => (bool) env('MODULE_TODOS_DEFAULT_ENABLED', false),
            'permissions' => [
                'Todos' => [
                    'todos.settings.manage' => 'Control which roles todos can be assigned to',
                ],
            ],
        ],

        'health' => [
            'label' => 'System Health',
            'description' => 'Health checks for the database, cache, queue and disk space, with an admin dashboard and a JSON endpoint for external uptime monitors.',
            'provider' => HealthServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'System Health' => [
                    'health.dashboard.view' => 'View the system health dashboard',
                    'health.settings.manage' => 'Change which checks run and endpoint access',
                ],
            ],
        ],

        'maintenance' => [
            'label' => 'Maintenance Mode',
            'description' => 'A branded maintenance page with an admin toggle, wrapping artisan down/up.',
            'provider' => MaintenanceServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Maintenance' => [
                    'maintenance.status.toggle' => 'View and flip the live maintenance-mode switch',
                ],
            ],
        ],

        'backups' => [
            'label' => 'Database Backups',
            'description' => 'Scheduled database and file backups, retention cleanup, health monitoring and a manual "run now" button.',
            'provider' => BackupsServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Backups' => [
                    'backups.dashboard.view' => 'View backup history and health status',
                    'backups.settings.manage' => 'Change backup settings and trigger a manual backup',
                ],
            ],
        ],

        'schedule-monitoring' => [
            'label' => 'Scheduled Task Monitoring',
            'description' => 'Tracks every scheduled task\'s last run and flags anything overdue — catches a dead cron, not just a failed job.',
            'provider' => ScheduleMonitoringServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Scheduled Tasks' => [
                    'schedule-monitoring.dashboard.view' => 'View monitored scheduled tasks',
                    'schedule-monitoring.settings.manage' => 'Change missed-task alert settings',
                ],
            ],
        ],

        'monitoring' => [
            'label' => 'Performance & Error Tracking',
            'description' => 'Laravel Pulse performance dashboards plus Sentry or Flare error tracking with full stack traces.',
            'provider' => MonitoringServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Monitoring' => [
                    'monitoring.dashboard.view' => 'View the Pulse dashboard and recent exceptions',
                    'monitoring.settings.manage' => 'Change monitoring/error-tracking settings',
                ],
            ],
        ],

        'queue-monitoring' => [
            'label' => 'Queue Monitoring',
            'description' => 'Job throughput and failed jobs, read from Pulse (enable Performance Monitoring too) or a dedicated queue monitor package.',
            'provider' => QueueMonitoringServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Queue Monitoring' => [
                    'queue-monitoring.dashboard.view' => 'View queue throughput and failed jobs',
                ],
            ],
        ],

        'media' => [
            'label' => 'Media Library',
            'description' => 'A shared file upload endpoint any module can attach files to, plus a browsable admin library for storage oversight.',
            'provider' => MediaServiceProvider::class,
            'default_enabled' => true,
            'permissions' => [
                'Media Library' => [
                    'media.library.view' => 'Browse every uploaded attachment',
                    'media.settings.manage' => 'Change the storage disk, max size and allowed file types',
                    'media.attachments.upload' => 'Upload a file',
                    'media.attachments.delete' => 'Delete an uploaded attachment',
                ],
            ],
        ],

    ],

];
