<?php

/*
|--------------------------------------------------------------------------
| Tenant permission matrix
|--------------------------------------------------------------------------
|
| Capabilities per business role (docs/SAAS-BACKEND-PLAN.md §5.2). Code-defined
| and independent from spatie/staff RBAC. Resolve through BusinessAccess::can().
|
| Employee capabilities that depend on the book or on the entry owner
| (`entries.update.own`, `totals.view`) are narrowed further by Phase 2.
|
*/

$admin = [
    'business.view', 'business.update',
    'team.manage',
    'books.view', 'books.manage', 'accounts.manage', 'transfers.create',
    'reference.manage', 'contacts.create',
    'entries.create', 'entries.update.any', 'entries.delete.any',
    'totals.view',
    'reports.view', 'data.export', 'data.import',
    'coach.use', 'reconcile', 'rules.manage',
    'operations.manage', 'records.delete',
    'payments.review', 'expenses.field', 'expenses.reimburse',
    'collections.request', 'collections.issue',
];

return [

    // Every business action a team role can allow (the Roles & Permissions page lists these as system permissions).
    'catalog' => [
        'business.view' => true,
        'business.update' => true,
        'business.delete' => true,
        'business.transfer' => true,
        'business.billing' => true,
        'team.manage' => true,
        'books.view' => true,
        'books.manage' => true,
        'accounts.manage' => true,
        'transfers.create' => true,
        'reference.manage' => true,
        'contacts.create' => true,
        'entries.create' => true,
        'entries.update.any' => true,
        'entries.update.own' => true,
        'entries.delete.any' => true,
        'entries.delete.own' => true,
        'totals.view' => true,
        'reports.view' => true,
        'data.export' => true,
        'data.import' => true,
        'coach.use' => true,
        'reconcile' => true,
        'rules.manage' => true,
        'operations.manage' => true,
        'records.delete' => true,
        'payments.review' => true,
        'expenses.field' => true,
        'expenses.reimburse' => true,
        'collections.request' => true,
        'collections.issue' => true,
        'books.scoped' => true,
    ],

    'roles' => [
        'primary_admin' => [
            ...$admin,
            'business.delete', 'business.transfer', 'business.billing',
        ],

        'admin' => $admin,

        'accountant' => [
            'business.view',
            'books.view',
            'reference.manage', 'contacts.create',
            'entries.create', 'entries.update.any',
            'totals.view',
            'reports.view', 'data.export',
            'reconcile', 'rules.manage', 'transfers.create',
            'operations.manage', 'records.delete',
            'payments.review', 'expenses.field', 'expenses.reimburse',
            'collections.request', 'collections.issue',
        ],

        // Keeps the books up to date: records and corrects entries in every cashbook and matches the bank, but sees
        // no reports or downloads, cannot delete entries and does not change categories, rules or settings.
        'bookkeeper' => [
            'business.view',
            'books.view',
            'contacts.create',
            'entries.create', 'entries.update.any',
            'totals.view',
            'reconcile', 'transfers.create',
            'operations.manage',
            'collections.request',
        ],

        // Drivers and delivery people: record what they spend in the field, only in the cashbooks they are given.
        'field_staff' => [
            'business.view',
            'books.view', 'books.scoped',
            'entries.create',
            'expenses.field',
        ],

        'employee' => [
            'business.view',
            'books.view',
            'contacts.create',
            'entries.create', 'entries.update.own', 'entries.delete.own',
            'operations.manage',
        ],

        // An accounting firm with view-only access: sees the books, totals and reports and can download them.
        'viewer' => [
            'business.view',
            'books.view',
            'totals.view',
            'reports.view', 'data.export',
        ],
    ],

    'invitation_ttl_days' => 7,

    // Employees may edit/delete their own entries only inside this window.
    'employee_edit_window_hours' => 24,

    // A deleted entry can be restored for this long.
    'entry_undo_window_minutes' => 60,

    'staff_sizes' => ['1', '2-5', '6-10', '11-50', '50+'],

    // Weighted fields behind the "profile strength" meter (sum = 100).
    'profile_weights' => [
        'name' => 10,
        'business_category_id' => 15,
        'business_type_id' => 10,
        'address' => 10,
        'city' => 10,
        'country' => 10,
        'staff_size' => 10,
        'phone' => 10,
        'email' => 10,
        'tax_number' => 5,
    ],
];
