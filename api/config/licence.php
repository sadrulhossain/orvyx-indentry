<?php

/*
| Licence flags. One flag per installable module; a module is on unless it is named in
| LICENCE_DISABLED (comma separated, e.g. "crm,claims"). A switched-off module disappears from the
| menu (App\Support\MenuTree) and its routes answer 404 (middleware `licence:<module>`).
| A module's key is also the prefix of its permissions ("crm.view"). Core modules (settings, users,
| roles, menus, audit, number_series) are always on and are not listed.
*/

return [

    'modules' => [
        'master_data', 'currencies', 'parties', 'items', 'crm', 'quotations', 'approvals', 'orders', 'shipments',
        'after_shipment', 'commission', 'commission_statement', 'ledgers', 'reports',
        // second release
        'sales_targets', 'buyer_portal', 'notifications', 'claims',
    ],

    // Permission modules that belong to a licensed module under another name (buyers.view is part of 'parties').
    'permission_modules' => ['buyers' => 'parties', 'principals' => 'parties', 'sales_persons' => 'parties', 'item_templates' => 'items', 'price_lists' => 'items', 'leads' => 'crm', 'activities' => 'crm', 'calendar' => 'crm', 'proforma_invoices' => 'orders', 'purchase_orders' => 'orders', 'letters_of_credit' => 'orders', 'commission_rules' => 'commission', 'commissions' => 'commission', 'commission_invoices' => 'commission', 'money_receipts' => 'commission', 'payment_vouchers' => 'commission', 'approval_rules' => 'approvals', 'inspections' => 'approvals', 'serial_records' => 'after_shipment', 'shipment_batches' => 'after_shipment', 'spare_supplies' => 'after_shipment'],

    'disabled' => array_values(array_filter(array_map('trim', explode(',', (string) env('LICENCE_DISABLED', ''))))),

];
