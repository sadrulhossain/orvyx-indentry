<?php

namespace Database\Seeders;

/** After-shipment records: serial numbers (with installation and warranty), batches and spares supplied. Permissions and menu only. */
class AfterShipmentModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new ShipmentsModuleSeeder)->run();
    }

    protected function menus(): array
    {
        return [
            ['title' => 'After shipment', 'sort' => 45, 'children' => [
                ['title' => 'Serial numbers', 'permission' => 'serial_records.view', 'path' => '/serial-records', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Batches', 'permission' => 'shipment_batches.view', 'path' => '/shipment-batches', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Spares supplied', 'permission' => 'spare_supplies.view', 'path' => '/spare-supplies', 'icon' => 'list', 'sort' => 30],
            ]],
        ];
    }
}
