<?php

namespace Database\Seeders;

use App\Models\ApprovalRule;
use App\Models\Inspection;
use App\Models\Quotation;
use App\Services\NumberSeriesService;

/**
 * Two sample approval rules and three sample inspections (dummy places and people, no real data). Rules are found by name and
 * inspections by location, so re-seeding never duplicates or overwrites an edit. Needs the quotations module.
 */
class ApprovalsModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new QuotationsModuleSeeder)->run();

        foreach ([['Discount over 10%', 'discount_percent_over', 10], ['Margin under 10%', 'margin_percent_under', 10]] as [$name, $trigger, $threshold]) {
            ApprovalRule::query()->firstOrCreate(['name' => $name], ['document_type' => 'quotation', 'trigger' => $trigger, 'threshold' => $threshold, 'active' => true]);
        }

        $quotations = Quotation::query()->orderBy('id')->get();
        $samples = [
            ['Sample site A (planned)', 'pre_shipment', 'planned', null, 1, 6],
            ['Sample site B (done)', 'factory_acceptance', 'done', 'passed', 2, -8],
            ['Sample site C (planned)', 'incoming', 'planned', null, 0, 15],
        ];

        foreach ($samples as [$location, $type, $status, $result, $index, $days]) {
            if (Inspection::query()->where('location', $location)->exists() || $quotations->isEmpty()) {
                continue;
            }

            $quotation = $quotations[$index % $quotations->count()];
            $inspection = Inspection::query()->create([
                'code' => app(NumberSeriesService::class)->issue('inspection'), 'type' => $type, 'status' => $status, 'result' => $result,
                'quotation_id' => $quotation->id, 'buyer_id' => $quotation->buyer_id, 'principal_id' => $quotation->principal_id,
                'inspector_name' => 'Sample Inspector', 'scheduled_on' => now()->addDays($days)->toDateString(), 'location' => $location,
                'completed_on' => $status === 'done' ? now()->addDays($days)->toDateString() : null,
                'findings' => $status === 'done' ? 'Goods match the order. Packing and labels are in order.' : null,
            ]);
            $inspection->lines()->create(['description' => 'Sample goods', 'qty_inspected' => 100, 'qty_accepted' => $status === 'done' ? 100 : null, 'qty_rejected' => $status === 'done' ? 0 : null]);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Sales', 'sort' => 28, 'children' => [
                ['title' => 'Approvals', 'permission' => 'approvals.view', 'path' => '/approvals', 'icon' => 'check', 'sort' => 20],
                ['title' => 'Inspections', 'permission' => 'inspections.view', 'path' => '/inspections', 'icon' => 'list', 'sort' => 30],
            ]],
            ['title' => 'Setup', 'sort' => 60, 'children' => [
                ['title' => 'Approval rules', 'permission' => 'approval_rules.view', 'path' => '/approval-rules', 'icon' => 'shield', 'sort' => 70],
            ]],
        ];
    }
}
