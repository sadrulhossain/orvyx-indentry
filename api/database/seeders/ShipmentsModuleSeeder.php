<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Port;
use App\Models\Shipment;
use App\Services\NumberSeriesService;

/**
 * A booked sample shipment for the sample order, carrying about half of each line, with the standard paper checklist (dummy data only).
 * Found by the order, so re-seeding never duplicates. Needs the orders module.
 */
class ShipmentsModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new OrdersModuleSeeder)->run();

        $order = Order::query()->where('buyer_po_ref', 'SAMPLE-PO-001')->first();

        if ($order === null || $order->shipments()->exists()) {
            return;
        }

        $shipment = new Shipment;
        $shipment->forceFill([
            'code' => app(NumberSeriesService::class)->issue('shipment'), 'order_id' => $order->id, 'status' => 'booked', 'mode' => 'sea', 'carrier' => 'Sample Lines',
            'vessel_or_flight' => 'MV Sample', 'port_of_loading_id' => Port::query()->orderBy('id')->value('id'), 'port_of_discharge_id' => $order->port_id,
            'etd' => today()->addDays(10)->toDateString(), 'eta' => today()->addDays(30)->toDateString(),
        ])->save();

        foreach ($order->lines()->get() as $line) {
            $shipment->lines()->create(['order_line_id' => $line->id, 'qty' => round((float) $line->qty / 2, 3)]);
        }

        foreach (config('shipments.documents') as $kind => [, $required]) {
            $shipment->documents()->create(['kind' => $kind, 'required' => $required, 'received' => false]);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Orders', 'sort' => 30, 'children' => [
                ['title' => 'Shipments', 'permission' => 'shipments.view', 'path' => '/shipments', 'icon' => 'list', 'sort' => 50],
            ]],
        ];
    }
}
