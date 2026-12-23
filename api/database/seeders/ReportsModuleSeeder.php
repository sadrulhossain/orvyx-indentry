<?php

namespace Database\Seeders;

use App\Models\Menu;

/** One menu entry per report. The reports read the sample orders and commission, so the commission billing module's data is loaded first. */
class ReportsModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        // The single "Reports" entry of earlier releases.
        Menu::query()->where('path', '/reports')->delete();

        parent::run();

        (new CommissionBillingModuleSeeder)->run();
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Reports', 'sort' => 50, 'children' => [
                ['title' => 'Sales report', 'permission' => 'reports.view', 'path' => '/reports/sales', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Commission statement', 'permission' => 'commission_statement.view', 'path' => '/reports/commission', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Commission receivable', 'permission' => 'commission_statement.view', 'path' => '/reports/receivables', 'icon' => 'list', 'sort' => 30],
            ]],
        ];
    }
}
