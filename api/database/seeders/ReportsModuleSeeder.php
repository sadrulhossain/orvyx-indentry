<?php

namespace Database\Seeders;

/** The Reports menu entry. The reports read the sample orders and commission, so the commission billing module's data is loaded first. */
class ReportsModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new CommissionBillingModuleSeeder)->run();
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Reports', 'sort' => 50, 'children' => [
                ['title' => 'Reports', 'permission' => 'reports.view', 'path' => '/reports', 'icon' => 'list', 'sort' => 10],
            ]],
        ];
    }
}
