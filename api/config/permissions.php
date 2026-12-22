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
        'item_templates' => [
            'view' => 'View item templates and their spec fields',
            'create' => 'Create item templates',
            'update' => 'Edit item templates and their spec fields',
            'delete' => 'Delete item templates',
        ],
        'items' => [
            'view' => 'View items, their specs, files and current prices',
            'create' => 'Create items',
            'update' => 'Edit items, their specs and files',
            'delete' => 'Delete items',
        ],
        'price_lists' => [
            'view' => 'View price lists and their lines',
            'create' => 'Create and duplicate price lists',
            'update' => 'Edit draft price lists and their lines, import lines, activate and archive',
            'delete' => 'Delete draft price lists',
        ],
        'leads' => [
            'view' => 'View leads, their items and files',
            'create' => 'Create leads',
            'update' => 'Edit leads, move them between stages, and manage their items and files',
            'delete' => 'Delete leads',
            'convert' => 'Convert a lead into a buyer',
        ],
        'activities' => [
            'view' => 'View activities',
            'create' => 'Create activities',
            'update' => 'Edit activities and mark them done',
            'delete' => 'Delete activities',
        ],
        'calendar' => [
            'view' => 'View the calendar',
        ],
        'quotations' => [
            'view' => 'View quotations',
            'create' => 'Create and revise quotations',
            'update' => 'Edit draft quotations, record the buyer\'s answer and cancel',
            'delete' => 'Delete draft quotations',
            'send' => 'Send quotations to buyers',
            'view_cost' => 'See and enter the internal cost and margin on quotations',
        ],
        'approval_rules' => [
            'view' => 'View approval rules',
            'create' => 'Create approval rules',
            'update' => 'Edit approval rules',
            'delete' => 'Delete approval rules',
        ],
        'approvals' => [
            'view' => 'View approval requests',
            'request' => 'Ask for approval of a quotation',
            'decide' => 'Approve or reject requests',
        ],
        'inspections' => [
            'view' => 'View inspections',
            'create' => 'Plan inspections',
            'update' => 'Edit inspections and record results',
            'delete' => 'Delete inspections',
        ],
        'orders' => [
            'view' => 'View orders',
            'create' => 'Create orders',
            'update' => 'Edit orders',
            'delete' => 'Delete draft orders',
            'confirm' => 'Confirm and cancel orders',
            'view_cost' => 'See the internal cost on orders',
        ],
        'proforma_invoices' => [
            'view' => 'View proforma invoices',
            'create' => 'Create proforma invoices',
            'update' => 'Edit, issue and cancel proforma invoices',
        ],
        'purchase_orders' => [
            'view' => 'View purchase orders',
            'create' => 'Create purchase orders',
            'update' => 'Edit and cancel purchase orders',
            'issue' => 'Issue purchase orders to principals',
        ],
        'letters_of_credit' => [
            'view' => 'View letters of credit',
            'create' => 'Record letters of credit',
            'update' => 'Edit letters of credit and record amendments',
        ],
        'shipments' => [
            'view' => 'View shipments',
            'create' => 'Plan shipments',
            'update' => 'Edit and book shipments',
            'delete' => 'Delete planned shipments',
            'ship' => 'Mark shipments shipped, arrived and delivered',
        ],
        'serial_records' => [
            'view' => 'View serial numbers, installation and warranty',
            'create' => 'Record serial numbers',
            'update' => 'Edit serial numbers, installation and warranty',
            'delete' => 'Delete serial numbers',
        ],
        'shipment_batches' => [
            'view' => 'View shipment batches',
            'create' => 'Record shipment batches',
            'update' => 'Edit shipment batches',
            'delete' => 'Delete shipment batches',
        ],
        'spare_supplies' => [
            'view' => 'View spares supplied',
            'create' => 'Record spares supplied',
            'update' => 'Edit spares supplied',
            'delete' => 'Delete spares supplied',
        ],
        'commission_rules' => [
            'view' => 'View commission rules',
            'create' => 'Create commission rules',
            'update' => 'Edit commission rules',
            'delete' => 'Delete commission rules',
        ],
        'commissions' => [
            'view' => 'View accrued commission',
            'accrue' => 'Recalculate open commission of a shipment',
        ],
        'commission_invoices' => [
            'view' => 'View commission invoices',
            'create' => 'Create commission invoices',
            'update' => 'Edit draft commission invoices',
            'delete' => 'Delete draft commission invoices',
            'issue' => 'Issue and cancel commission invoices',
        ],
        'money_receipts' => [
            'view' => 'View money receipts',
            'create' => 'Record money received',
            'void' => 'Void money receipts',
        ],
        'payment_vouchers' => [
            'view' => 'View payment vouchers',
            'create' => 'Pay out sales shares',
            'void' => 'Void payment vouchers',
        ],
        'ledgers' => [
            'view' => 'View principal and sales person ledgers',
        ],
        'reports' => [
            'view' => 'View the sales report',
        ],
        'commission_statement' => [
            'view' => 'View the commission statement and receivables',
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
            'item_templates.view', 'item_templates.create', 'item_templates.update', 'item_templates.delete',
            'items.view', 'items.create', 'items.update', 'items.delete',
            'price_lists.view', 'price_lists.create', 'price_lists.update', 'price_lists.delete',
            'leads.view', 'leads.create', 'leads.update', 'leads.delete', 'leads.convert', 'activities.view', 'activities.create', 'activities.update', 'activities.delete', 'calendar.view',
            'quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete', 'quotations.send', 'quotations.view_cost',
            'approval_rules.view', 'approval_rules.create', 'approval_rules.update', 'approval_rules.delete', 'approvals.view', 'approvals.request', 'approvals.decide', 'inspections.view', 'inspections.create', 'inspections.update', 'inspections.delete',
            'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.confirm', 'orders.view_cost', 'proforma_invoices.view', 'proforma_invoices.create', 'proforma_invoices.update', 'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.update', 'purchase_orders.issue', 'letters_of_credit.view', 'letters_of_credit.create', 'letters_of_credit.update', 'shipments.view', 'shipments.create', 'shipments.update', 'shipments.delete', 'shipments.ship',
            'commission_rules.view', 'commission_rules.create', 'commission_rules.update', 'commission_rules.delete', 'commissions.view', 'commissions.accrue',
            'commission_invoices.view', 'commission_invoices.create', 'commission_invoices.update', 'commission_invoices.delete', 'commission_invoices.issue', 'money_receipts.view', 'money_receipts.create', 'money_receipts.void', 'payment_vouchers.view', 'payment_vouchers.create', 'payment_vouchers.void', 'ledgers.view', 'reports.view', 'commission_statement.view',
            'serial_records.view', 'serial_records.create', 'serial_records.update', 'serial_records.delete', 'shipment_batches.view', 'shipment_batches.create', 'shipment_batches.update', 'shipment_batches.delete', 'spare_supplies.view', 'spare_supplies.create', 'spare_supplies.update', 'spare_supplies.delete',
        ],
        'manager' => [
            'dashboard.view', 'settings.view', 'number_series.view', 'users.view', 'audit.view',
            'master_data.view', 'master_data.create', 'master_data.update', 'currencies.view', 'currencies.create', 'currencies.update',
            'buyers.view', 'buyers.create', 'buyers.update', 'buyers.assign',
            'principals.view', 'principals.create', 'principals.update',
            'sales_persons.view', 'sales_persons.create', 'sales_persons.update',
            'item_templates.view', 'item_templates.create', 'item_templates.update',
            'items.view', 'items.create', 'items.update',
            'price_lists.view', 'price_lists.create', 'price_lists.update',
            'leads.view', 'leads.create', 'leads.update', 'leads.convert', 'activities.view', 'activities.create', 'activities.update', 'calendar.view',
            'quotations.view', 'quotations.create', 'quotations.update', 'quotations.send', 'quotations.view_cost',
            'approval_rules.view', 'approval_rules.create', 'approval_rules.update', 'approvals.view', 'approvals.request', 'approvals.decide', 'inspections.view', 'inspections.create', 'inspections.update',
            'orders.view', 'orders.create', 'orders.update', 'orders.confirm', 'orders.view_cost', 'proforma_invoices.view', 'proforma_invoices.create', 'proforma_invoices.update', 'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.update', 'purchase_orders.issue', 'letters_of_credit.view', 'letters_of_credit.create', 'letters_of_credit.update', 'shipments.view', 'shipments.create', 'shipments.update', 'shipments.ship',
            'commission_rules.view', 'commission_rules.create', 'commission_rules.update', 'commissions.view', 'commissions.accrue',
            'commission_invoices.view', 'commission_invoices.create', 'commission_invoices.update', 'commission_invoices.issue', 'money_receipts.view', 'money_receipts.create', 'payment_vouchers.view', 'payment_vouchers.create', 'ledgers.view', 'reports.view', 'commission_statement.view',
            'serial_records.view', 'serial_records.create', 'serial_records.update', 'serial_records.delete', 'shipment_batches.view', 'shipment_batches.create', 'shipment_batches.update', 'shipment_batches.delete', 'spare_supplies.view', 'spare_supplies.create', 'spare_supplies.update', 'spare_supplies.delete',
        ],
        'sales' => ['dashboard.view', 'master_data.view', 'currencies.view', 'buyers.view', 'buyers.create', 'buyers.update', 'principals.view', 'sales_persons.view', 'item_templates.view', 'items.view', 'items.create', 'items.update', 'price_lists.view', 'leads.view', 'leads.create', 'leads.update', 'leads.convert', 'activities.view', 'activities.create', 'activities.update', 'activities.delete', 'calendar.view', 'quotations.view', 'quotations.create', 'quotations.update', 'quotations.send', 'approvals.view', 'approvals.request', 'inspections.view', 'inspections.create', 'inspections.update', 'orders.view', 'orders.create', 'orders.update', 'proforma_invoices.view', 'proforma_invoices.create', 'purchase_orders.view', 'letters_of_credit.view', 'shipments.view', 'shipments.create', 'shipments.update', 'reports.view', 'serial_records.view', 'serial_records.create', 'serial_records.update', 'shipment_batches.view', 'shipment_batches.create', 'shipment_batches.update', 'spare_supplies.view', 'spare_supplies.create', 'spare_supplies.update'],
        'accounts' => ['dashboard.view', 'number_series.view', 'master_data.view', 'currencies.view', 'currencies.create', 'currencies.update', 'buyers.view', 'principals.view', 'sales_persons.view', 'item_templates.view', 'items.view', 'price_lists.view', 'price_lists.create', 'price_lists.update', 'quotations.view', 'quotations.view_cost', 'approvals.view', 'inspections.view', 'orders.view', 'orders.view_cost', 'proforma_invoices.view', 'proforma_invoices.create', 'proforma_invoices.update', 'purchase_orders.view', 'letters_of_credit.view', 'letters_of_credit.create', 'letters_of_credit.update', 'shipments.view', 'commission_rules.view', 'commissions.view', 'commission_invoices.view', 'commission_invoices.create', 'commission_invoices.update', 'commission_invoices.issue', 'money_receipts.view', 'money_receipts.create', 'money_receipts.void', 'payment_vouchers.view', 'payment_vouchers.create', 'payment_vouchers.void', 'ledgers.view', 'reports.view', 'commission_statement.view'],
        'viewer' => ['dashboard.view', 'master_data.view', 'currencies.view', 'buyers.view', 'principals.view', 'sales_persons.view', 'item_templates.view', 'items.view', 'price_lists.view', 'leads.view', 'activities.view', 'calendar.view', 'quotations.view', 'approvals.view', 'inspections.view', 'orders.view', 'proforma_invoices.view', 'purchase_orders.view', 'letters_of_credit.view', 'shipments.view', 'reports.view', 'serial_records.view', 'shipment_batches.view', 'spare_supplies.view'],
    ],

    /* Seeded roles that cannot be renamed or deleted (the superadmin role is always protected). */
    'system_roles' => ['admin', 'manager', 'sales', 'accounts', 'viewer'],

];
