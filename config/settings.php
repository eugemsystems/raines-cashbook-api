<?php

/*
|--------------------------------------------------------------------------
| System Settings Registry
|--------------------------------------------------------------------------
|
| Every DB-backed, admin-editable setting the app supports (build plan,
| Section 9). Each entry maps a `settings.key` row to the real Laravel
| config path it overrides at boot (see SettingsServiceProvider) — adding
| a new configurable setting is just adding a row here, no new sync code.
|
| - group/label/type drive the admin UI (resources/js/pages/settings/system.tsx).
| - secret: true means the value is never sent back to the browser once
|   saved (Section 6.9-style: don't let a stored secret leak back out).
| - public: true means the value is safe to expose on the unauthenticated
|   GET /api/v1/settings/public endpoint (e.g. the logo, the reCAPTCHA
|   site key — never a secret).
|
*/

return [

    // The permission needed to see or change each settings group. A group
    // with no entry here can't be edited by anyone but a super-admin.
    'group_permissions' => [
        'branding' => 'core.branding.manage',
        'mail' => 'core.mail.manage',
        'google' => 'core.sign_in.manage',
        'github' => 'core.sign_in.manage',
        'recaptcha' => 'core.sign_in.manage',
        'compliance' => 'core.compliance.manage',
        'security' => 'core.security_policy.manage',
        'communications' => 'core.communications.manage',
        'tables' => 'core.tables.manage',
        'todos' => 'todos.settings.manage',
        'health' => 'health.settings.manage',
        'maintenance' => 'maintenance.status.toggle',
        'backups' => 'backups.settings.manage',
        'schedule-monitoring' => 'schedule-monitoring.settings.manage',
        'monitoring' => 'monitoring.settings.manage',
        'media' => 'media.settings.manage',
        'coach' => 'coach.settings.manage',
    ],

    'definitions' => [

        'branding.logo_path' => [
            'config' => null,
            'group' => 'branding',
            'label' => 'Logo',
            'type' => 'file',
            'secret' => false,
            'public' => true,
        ],

        'branding.logo_dark_path' => [
            'config' => null,
            'group' => 'branding',
            'label' => 'Logo (dark mode)',
            'type' => 'file',
            'secret' => false,
            'public' => true,
        ],

        'branding.favicon_path' => [
            'config' => null,
            'group' => 'branding',
            'label' => 'Favicon',
            'type' => 'file',
            'secret' => false,
            'public' => true,
        ],

        'mail.host' => [
            'config' => 'mail.mailers.smtp.host',
            'group' => 'mail',
            'label' => 'SMTP host',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'mail.port' => [
            'config' => 'mail.mailers.smtp.port',
            'group' => 'mail',
            'label' => 'SMTP port',
            'type' => 'number',
            'secret' => false,
            'public' => false,
        ],
        'mail.username' => [
            'config' => 'mail.mailers.smtp.username',
            'group' => 'mail',
            'label' => 'SMTP username',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'mail.password' => [
            'config' => 'mail.mailers.smtp.password',
            'group' => 'mail',
            'label' => 'SMTP password',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'mail.encryption' => [
            'config' => 'mail.mailers.smtp.scheme',
            'group' => 'mail',
            'label' => 'Encryption (smtp = STARTTLS, smtps = SSL/TLS; tls and ssl also accepted)',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'mail.from_address' => [
            'config' => 'mail.from.address',
            'group' => 'mail',
            'label' => 'From address',
            'type' => 'email',
            'secret' => false,
            'public' => false,
        ],
        'mail.from_name' => [
            'config' => 'mail.from.name',
            'group' => 'mail',
            'label' => 'From name',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

        'services.google.client_id' => [
            'config' => 'services.google.client_id',
            'group' => 'google',
            'label' => 'Google client ID',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'services.google.client_secret' => [
            'config' => 'services.google.client_secret',
            'group' => 'google',
            'label' => 'Google client secret',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],

        'services.github.client_id' => [
            'config' => 'services.github.client_id',
            'group' => 'github',
            'label' => 'GitHub client ID',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'services.github.client_secret' => [
            'config' => 'services.github.client_secret',
            'group' => 'github',
            'label' => 'GitHub client secret',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],

        'services.recaptcha.site_key' => [
            'config' => 'services.recaptcha.site_key',
            'group' => 'recaptcha',
            'label' => 'reCAPTCHA site key',
            'type' => 'text',
            'secret' => false,
            'public' => true,
        ],
        'services.recaptcha.secret_key' => [
            'config' => 'services.recaptcha.secret_key',
            'group' => 'recaptcha',
            'label' => 'reCAPTCHA secret key',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],

        'compliance.deletion_grace_period_days' => [
            'config' => 'compliance.deletion_grace_period_days',
            'group' => 'compliance',
            'label' => 'Deleted account grace period (days)',
            'type' => 'number',
            'secret' => false,
            'public' => false,
        ],

        'security.require_2fa_globally' => [
            'config' => null,
            'group' => 'security',
            'label' => 'Require two-factor authentication for every user',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],

        'security.require_2fa_for_roles' => [
            'config' => null,
            'group' => 'security',
            'label' => 'Also require it for these roles specifically (comma-separated, e.g. super-admin,level1)',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

        'security.max_concurrent_sessions' => [
            'config' => null,
            'group' => 'security',
            'label' => 'Max concurrent sessions/devices per user (0 = unlimited)',
            'type' => 'number',
            'secret' => false,
            'public' => false,
        ],

        // How many rows every data table shows per page until a person picks
        // their own (the DataTable component reads this via the shared
        // `tableDefaults` Inertia prop).
        'tables.default_page_size' => [
            'config' => null,
            'group' => 'tables',
            'label' => 'Default rows per page',
            'type' => 'select',
            'options' => ['10', '25', '50', '100'],
            'secret' => false,
            'public' => false,
        ],

        // Communication channels — the database channel (Laravel's own
        // notifications table) is always on and isn't listed here, it
        // needs no configuration. Every channel below is additive: when
        // enabled and fully configured, security notifications also relay
        // through it, alongside (not instead of) email and the database.
        'communications.email_enabled' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Email notifications (on by default)',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'communications.slack_enabled' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Slack notifications',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'communications.slack_webhook_url' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Slack incoming webhook URL',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.sms_enabled' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'SMS notifications (via Twilio)',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'communications.sms_account_sid' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Twilio Account SID',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.sms_auth_token' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Twilio Auth Token',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'communications.sms_from_number' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'SMS from number',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.sms_to_number' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'SMS relay destination (e.g. an on-call phone)',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.whatsapp_enabled' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'WhatsApp notifications (via Twilio)',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'communications.whatsapp_from_number' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'WhatsApp from number',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.whatsapp_to_number' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'WhatsApp relay destination',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'communications.telegram_enabled' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Telegram notifications',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'communications.telegram_bot_token' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Telegram bot token',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'communications.telegram_chat_id' => [
            'config' => null,
            'group' => 'communications',
            'label' => 'Telegram relay chat ID',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

        'todos.assignable_roles' => [
            'config' => null,
            'group' => 'todos',
            'label' => 'Restrict assignment to these roles (comma-separated, e.g. admin,finance). Leave blank to let anyone assign a todo to anyone else.',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

        'coach.api_key' => [
            'config' => 'services.anthropic.api_key',
            'group' => 'coach',
            'label' => 'Anthropic API key',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'coach.gemini_api_key' => [
            'config' => 'services.gemini.api_key',
            'group' => 'coach',
            'label' => 'Google Gemini API key (free tier, reads pasted records)',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'coach.model' => [
            'config' => 'coach.model',
            'group' => 'coach',
            'label' => 'Model id (leave blank for the default)',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

        'health.checks' => [
            'config' => null,
            'group' => 'health',
            'label' => 'Active checks (comma-separated: database,cache,queue,disk-space). Leave blank to run all of them.',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'health.public_endpoint' => [
            'config' => null,
            'group' => 'health',
            'label' => 'Allow GET /health without signing in (needed by most external uptime monitors)',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],

        'maintenance.message' => [
            'config' => null,
            'group' => 'maintenance',
            'label' => 'Message shown on the maintenance page',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'maintenance.eta' => [
            'config' => null,
            'group' => 'maintenance',
            'label' => "Estimated return time, shown as-is (e.g. '30 minutes' or '3:00 PM UTC')",
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],
        'maintenance.bypass_secret' => [
            'config' => null,
            'group' => 'maintenance',
            'label' => 'Bypass secret — staff can reach the app at /<secret> while it\'s down',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],

        'backups.disk' => [
            'config' => null,
            'group' => 'backups',
            'label' => 'Destination disk',
            'type' => 'select',
            'options' => ['local', 'public'],
            'secret' => false,
            'public' => false,
        ],
        'backups.schedule' => [
            'config' => null,
            'group' => 'backups',
            'label' => 'Schedule',
            'type' => 'select',
            'options' => ['daily', 'weekly'],
            'secret' => false,
            'public' => false,
        ],
        'backups.retention_days' => [
            'config' => null,
            'group' => 'backups',
            'label' => 'Retention (days)',
            'type' => 'number',
            'secret' => false,
            'public' => false,
        ],
        'backups.notify_on_failure' => [
            'config' => null,
            'group' => 'backups',
            'label' => 'Notify via Communications relays (Slack/SMS/WhatsApp/Telegram) on failure',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],

        'schedule-monitoring.notify_on_overdue' => [
            'config' => null,
            'group' => 'schedule-monitoring',
            'label' => 'Notify via Communications relays (Slack/SMS/WhatsApp/Telegram) when a task is overdue',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],

        'monitoring.pulse_enabled' => [
            'config' => null,
            'group' => 'monitoring',
            'label' => 'Enable Pulse (performance dashboards)',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'monitoring.error_tracking_enabled' => [
            'config' => null,
            'group' => 'monitoring',
            'label' => 'Enable error tracking',
            'type' => 'boolean',
            'secret' => false,
            'public' => false,
        ],
        'monitoring.error_tracking_provider' => [
            'config' => null,
            'group' => 'monitoring',
            'label' => 'Error tracking provider',
            'type' => 'select',
            'options' => ['sentry', 'flare'],
            'secret' => false,
            'public' => false,
        ],
        'monitoring.sentry_dsn' => [
            'config' => 'sentry.dsn',
            'group' => 'monitoring',
            'label' => 'Sentry DSN',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],
        'monitoring.flare_key' => [
            'config' => 'flare.key',
            'group' => 'monitoring',
            'label' => 'Flare API key',
            'type' => 'password',
            'secret' => true,
            'public' => false,
        ],

        'media.disk' => [
            'config' => null,
            'group' => 'media',
            'label' => 'Storage disk',
            'type' => 'select',
            'options' => ['public', 'local'],
            'secret' => false,
            'public' => false,
        ],
        'media.max_file_size_kb' => [
            'config' => null,
            'group' => 'media',
            'label' => 'Max file size (KB)',
            'type' => 'number',
            'secret' => false,
            'public' => false,
        ],
        'media.allowed_mime_types' => [
            'config' => null,
            'group' => 'media',
            'label' => 'Allowed file types (comma-separated, wildcards ok, e.g. image/*,application/pdf). Leave blank to allow any file.',
            'type' => 'text',
            'secret' => false,
            'public' => false,
        ],

    ],

];
