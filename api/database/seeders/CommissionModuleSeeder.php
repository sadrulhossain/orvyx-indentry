<?php

namespace Database\Seeders;

use App\Models\CommissionRule;
use App\Models\Principal;
use App\Models\Shipment;
use App\Services\CommissionService;

/**
 * Two sample commission rules (a general 5% and a 7% one for the first principal, with a share for the sales person) and the commission of
 * the sample shipment once it has left (dummy data only). Rules are found by name, so re-seeding never duplicates or overwrites an edit.
 * Needs the shipments module.
 */
class CommissionModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new ShipmentsModuleSeeder)->run();

        CommissionRule::query()->firstOrCreate(['name' => 'Standard 5%'], ['rate_percent' => 5, 'sales_share_percent' => 30, 'active' => true]);

        $principal = Principal::query()->orderBy('id')->first();

        if ($principal !== null) {
            CommissionRule::query()->firstOrCreate(['name' => 'Sample principal 7%'], ['principal_id' => $principal->id, 'rate_percent' => 7, 'sales_share_percent' => 30, 'active' => true]);
        }

        // The demo shipment has already left, so the commission screens have something to show.
        $shipment = Shipment::query()->where('status', 'booked')->orderBy('id')->first();

        if ($shipment !== null && $shipment->order->shipments()->where('status', 'shipped')->doesntExist()) {
            $shipment->update(['status' => 'shipped', 'shipped_on' => today()->toDateString(), 'bl_awb_number' => $shipment->bl_awb_number ?? 'SAMPLE-BL-001']);
            CommissionService::sync($shipment);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Accounts', 'sort' => 40, 'children' => [
                ['title' => 'Commission', 'permission' => 'commissions.view', 'path' => '/commissions', 'icon' => 'list', 'sort' => 10],
            ]],
            ['title' => 'Setup', 'sort' => 60, 'children' => [
                ['title' => 'Commission rules', 'permission' => 'commission_rules.view', 'path' => '/commission-rules', 'icon' => 'shield', 'sort' => 75],
            ]],
        ];
    }
}
