<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Services\CommissionService;
use App\Services\ShipmentService;
use Illuminate\Database\Seeder;

/**
 * Sample flow for demos: the sample shipment is moved to delivered, so the commission accrues and the dashboard and
 * reports have figures. Sample data only. Safe to repeat; it never runs from DatabaseSeeder (tests rely on the shipped
 * shipment), only from `make demo` and `make demo-reset`.
 */
class DemoFlowSeeder extends Seeder
{
    public function run(): void
    {
        (new ShipmentsModuleSeeder)->run();
        (new CommissionModuleSeeder)->run();

        $order = Order::query()->where('buyer_po_ref', 'SAMPLE-PO-001')->first();
        $shipment = $order?->shipments()->where('status', 'shipped')->first();

        if ($shipment === null) {
            return;
        }

        $shipment->forceFill(['status' => 'delivered', 'shipped_on' => today()->subDays(30)->toDateString(), 'arrived_on' => today()->subDays(5)->toDateString(), 'delivered_on' => today()->subDays(2)->toDateString()])->save();
        ShipmentService::syncOrder($order);
        CommissionService::sync($shipment);
    }
}
