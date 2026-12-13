<?php

/*
|--------------------------------------------------------------------------
| System Permission Registry
|--------------------------------------------------------------------------
|
| Every permission the application understands, grouped by the module/model
| it governs. This is the single source of truth PermissionSeeder reads to
| create rows in the `permissions` table — permissions are system-defined
| here, in code, not something an admin can create through the UI. What an
| admin CAN do through the UI (Section 6.3/6.11) is assign these existing
| permissions to a role or directly to a user.
|
| Adding a new module's permissions later is just adding a group here and
| re-running the seeder (Permission::findOrCreate() is idempotent) — no
| other wiring required for the permission to show up in the admin UI.
|
*/

return [

    /*
     * Permissions an elevation never lends, even if the lent role holds them —
     * they let the holder raise their own (or anyone's) access, which would
     * turn a temporary grant into a permanent escalation. They only count when
     * the user holds them through their own roles or direct permissions.
     */
    'never_lent' => [
        'core.users.manage_roles',
        'core.roles.manage',
        'core.users.elevate',
        'core.elevations.manage',
        'core.users.impersonate',
        'core.users.set_password',
    ],

    'groups' => [

        'Dashboard' => [
            'core.dashboard.view_overview' => 'View the system overview widgets on the dashboard',
        ],

        'Users' => [
            'core.users.view' => 'View users',
            'core.users.create' => 'Create users',
            'core.users.update' => 'Edit user profiles',
            'core.users.moderate' => 'Suspend / reactivate users',
            'core.users.block' => 'Block users (hard lockout)',
            'core.users.delete' => 'Delete (deactivate) users',
            'core.users.manage_roles' => "Manage users' role assignments",
            'core.users.impersonate' => 'Impersonate users',
            'core.users.elevate' => 'Grant temporary elevated access',
            'core.users.set_password' => "Set a user's password directly",
            'core.users.export' => "Download a copy of a user's data",
            'core.users.disable_2fa' => "Disable another user's two-factor authentication",
        ],

        'Roles & Permissions' => [
            'core.roles.manage' => 'Create/delete roles and assign permissions to roles or users',
        ],

        // One permission per settings page, so a role can be trusted with (say)
        // the mail settings without also being able to change branding.
        // General, Security and Appearance (personal) are each person's own
        // account and need no permission; only the admin-level piece of
        // Appearance — the default layout per role — has one.
        'Settings' => [
            'core.branding.manage' => 'Change branding (logos and favicon)',
            'core.mail.manage' => 'Change the mail (SMTP) settings',
            'core.sign_in.manage' => 'Change sign-in providers and bot protection',
            'core.compliance.manage' => 'Change compliance settings',
            'core.site_scripts.manage' => 'Add and change scripts on the website (chat widgets, analytics)',
            'core.security_policy.manage' => 'Change the security policy (2FA enforcement, session limits)',
            'core.communications.manage' => 'Change communication channels and send test messages',
            'core.modules.manage' => 'Turn modules on and off',
            'core.tables.manage' => 'Change the default data-table settings',
            'core.appearance.manage' => 'Set the default layout for each role',
        ],

        'Audit Log' => [
            'core.audit.view' => 'View the audit log',
        ],

        'Elevated Access' => [
            'core.elevations.manage' => 'View and revoke elevation grants',
        ],

        'IP Allowlist' => [
            'core.ip_allowlist.manage' => 'Manage the admin panel IP allowlist',
            'core.ip_allowlist.bypass' => 'Use the admin panel from any network, even when the allowlist restricts it',
        ],

    ],

];
