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
        'buyers' => [
            'view' => 'View buyers, their factories, contacts and files',
            'create' => 'Create buyers',
            'update' => 'Edit buyers, factories, contacts and files',
            'delete' => 'Delete buyers',
            'assign' => 'Assign buyers to sales persons and transfer them',
        ],
        'principals' => [
            'view' => 'View principals, their contacts, certificates and permissions',
            'create' => 'Create principals',
            'update' => 'Edit principals, contacts, certificates, permissions and PI images',
            'delete' => 'Delete principals',
        ],
        'sales_persons' => [
            'view' => 'View sales persons',
            'create' => 'Create sales persons',
            'update' => 'Edit sales persons',
            'delete' => 'Delete sales persons',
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
            'buyers.view', 'buyers.create', 'buyers.update', 'buyers.delete', 'buyers.assign',
            'principals.view', 'principals.create', 'principals.update', 'principals.delete',
            'sales_persons.view', 'sales_persons.create', 'sales_persons.update', 'sales_persons.delete',
            'master_data.view', 'master_data.create', 'master_data.update', 'master_data.delete',
            'currencies.view', 'currencies.create', 'currencies.update', 'currencies.delete',
        ],
        'manager' => [
            'dashboard.view', 'settings.view', 'number_series.view', 'users.view', 'audit.view',
            'master_data.view', 'master_data.create', 'master_data.update', 'currencies.view', 'currencies.create', 'currencies.update',
            'buyers.view', 'buyers.create', 'buyers.update', 'buyers.assign',
            'principals.view', 'principals.create', 'principals.update',
            'sales_persons.view', 'sales_persons.create', 'sales_persons.update',
        ],
        'sales' => ['dashboard.view', 'master_data.view', 'currencies.view', 'buyers.view', 'buyers.create', 'buyers.update', 'principals.view', 'sales_persons.view'],
        'accounts' => ['dashboard.view', 'number_series.view', 'master_data.view', 'currencies.view', 'currencies.create', 'currencies.update', 'buyers.view', 'principals.view', 'sales_persons.view'],
        'viewer' => ['dashboard.view', 'master_data.view', 'currencies.view', 'buyers.view', 'principals.view', 'sales_persons.view'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin', 'manager', 'sales', 'accounts', 'viewer'],

];
