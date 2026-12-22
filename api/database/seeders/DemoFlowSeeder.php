<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\SerialRecord;
use App\Models\Shipment;
use App\Models\ShipmentBatch;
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

        $this->sampleRecords($shipment);
    }

    /** A serial number (installed, in warranty), a batch and a spare for the delivered sample shipment, found by their numbers. */
    private function sampleRecords(Shipment $shipment): void
    {
        $line = $shipment->lines()->first();

        if ($line === null) {
            return;
        }

        $unit = SerialRecord::query()->firstOrCreate(['shipment_line_id' => $line->id, 'serial_number' => 'SAMPLE-SN-0001'], [
            'installation_status' => 'installed', 'installed_on' => today()->subDay()->toDateString(), 'installed_by' => 'Sample Engineer', 'site' => 'Unit 1', 'warranty_months' => 12,
        ]);
        ShipmentBatch::query()->firstOrCreate(['shipment_line_id' => $line->id, 'batch_no' => 'SAMPLE-B-001'], ['qty' => min(1, (float) $line->qty), 'mfg_date' => today()->subMonths(3)->toDateString(), 'expiry_date' => today()->addMonths(21)->toDateString()]);

        if ($unit->spares()->doesntExist()) {
            $unit->spares()->create(['item_id' => $line->orderLine->item_id, 'qty' => 1, 'supplied_on' => today()->toDateString()]);
        }
    }
}
