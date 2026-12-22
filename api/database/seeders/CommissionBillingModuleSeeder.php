<?php

namespace Database\Seeders;

/** The menu entries of commission billing and the ledgers. Needs the commission module (its sample commission is what gets billed). */
class CommissionBillingModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new CommissionModuleSeeder)->run();
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Accounts', 'sort' => 40, 'children' => [
                ['title' => 'Commission invoices', 'permission' => 'commission_invoices.view', 'path' => '/commission-invoices', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Money receipts', 'permission' => 'money_receipts.view', 'path' => '/money-receipts', 'icon' => 'list', 'sort' => 30],
                ['title' => 'Payment vouchers', 'permission' => 'payment_vouchers.view', 'path' => '/payment-vouchers', 'icon' => 'list', 'sort' => 40],
                ['title' => 'Ledgers', 'permission' => 'ledgers.view', 'path' => '/ledgers', 'icon' => 'list', 'sort' => 50],
            ]],
        ];
    }
}
