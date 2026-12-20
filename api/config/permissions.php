<?php

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
|
| The only place permissions are declared: module => [action => label]. The
| name is "<module>.<action>". Apply with `php artisan permissions:sync`
| (module seeders run it too). Every admin route must be guarded by one.
|
*/

return [

    'modules' => [
        'dashboard' => [
            'view' => 'View the dashboard',
        ],
        'users' => [
            'view' => 'View users and their sessions',
            'create' => 'Create users',
            'update' => 'Edit, suspend and sign out users',
            'delete' => 'Delete users',
        ],
        'roles' => [
            'view' => 'View roles and permissions',
            'create' => 'Create roles',
            'update' => 'Edit roles and their permissions',
            'delete' => 'Delete roles',
        ],
        'menus' => [
            'view' => 'View the menu tree',
            'create' => 'Add custom menu entries',
            'update' => 'Edit and reorder menus',
            'delete' => 'Delete custom menu entries',
        ],
        'settings' => [
            'view' => 'View settings',
            'update' => 'Edit settings',
        ],
        'audit' => [
            'view' => 'View the audit log',
        ],
        'notification_templates' => [
            'view' => 'View notification templates',
            'update' => 'Edit notification templates',
        ],
        'number_series' => [
            'view' => 'View number series',
            'update' => 'Edit number series',
        ],
        'master_data' => [
            'view' => 'View master data (categories, units, ports, terms, banks, HS codes...)',
            'create' => 'Create and import master data',
            'update' => 'Edit master data',
            'delete' => 'Delete master data',
        ],
        'currencies' => [
            'view' => 'View currencies and exchange rates',
            'create' => 'Create and import currencies and exchange rates',
            'update' => 'Edit currencies and exchange rates',
            'delete' => 'Delete currencies and exchange rates',
        ],
        // <make:module permissions> new modules are added above this line
    ],

    /*
    | Role => permissions granted when seeding (additive, never revokes). Each phase adds the grants
    | for its own modules here. The superadmin (Orvyx support) bypasses all checks.
    */
    'grants' => [
        'admin' => [
            'dashboard.view', 'settings.view', 'settings.update', 'number_series.view', 'number_series.update',
            'users.view', 'users.create', 'users.update', 'roles.view', 'audit.view', 'notification_templates.view',
            'master_data.view', 'master_data.create', 'master_data.update', 'master_data.delete',
            'currencies.view', 'currencies.create', 'currencies.update', 'currencies.delete',
        ],
        'manager' => [
            'dashboard.view', 'settings.view', 'number_series.view', 'users.view', 'audit.view',
            'master_data.view', 'master_data.create', 'master_data.update', 'currencies.view', 'currencies.create', 'currencies.update',
        ],
        'sales' => ['dashboard.view', 'master_data.view', 'currencies.view'],
        'accounts' => ['dashboard.view', 'number_series.view', 'master_data.view', 'currencies.view', 'currencies.create', 'currencies.update'],
        'viewer' => ['dashboard.view', 'master_data.view', 'currencies.view'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin', 'manager', 'sales', 'accounts', 'viewer'],

];
