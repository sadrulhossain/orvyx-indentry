<?php

namespace Database\Seeders;

use App\Models\Buyer;
use App\Models\Currency;
use App\Models\Item;
use App\Models\PaymentTerm;
use App\Models\PriceList;
use App\Models\Quotation;
use App\Models\SalesPerson;
use App\Models\ShippingTerm;
use App\Services\NumberSeriesService;
use App\Services\QuotationCalculator;

/**
 * Sample quotations (dummy buyers and prices, no real data), one sales price list to price them from. Each sample is found by its
 * delivery note, so re-seeding never adds a duplicate or overwrites an edit. Needs the catalogue, parties and the quotation number series.
 */
class QuotationsModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new NumberSeriesModuleSeeder)->run();
        (new CrmModuleSeeder)->run(); // leads, and through it the catalogue and parties

        $usd = Currency::query()->where('code', 'USD')->first();
        $this->salesPriceList($usd);

        $buyers = Buyer::query()->orderBy('id')->get();
        $samples = [
            ['Sample quotation 1 (draft)', 'draft', 0, [['I-CH-001', 500, 3.2, 0], ['I-CH-002', 200, 3.9, 5]]],
            ['Sample quotation 2 (sent)', 'sent', 1, [['I-SP-100', 2, 95000, 0]]],
            ['Sample quotation 3 (accepted)', 'accepted', 2, [['I-SPR-001', 40, 120, 0], ['I-SPR-002', 10, 340, 10]]],
        ];

        foreach ($samples as $i => [$note, $status, $buyerIndex, $lines]) {
            if (Quotation::query()->where('delivery_note', $note)->exists()) {
                continue;
            }

            $quotation = (new Quotation)->forceFill([
                'code' => app(NumberSeriesService::class)->issue('quotation'), 'revision' => 1, 'is_current' => true, 'status' => $status,
                'buyer_id' => $buyers[$buyerIndex % $buyers->count()]->id, 'sales_person_id' => SalesPerson::query()->orderBy('id')->value('id'),
                'quote_date' => now()->subDays(10 - $i * 3)->toDateString(), 'valid_until' => now()->addDays(20 + $i)->toDateString(), 'currency_id' => $usd->id,
                'payment_term_id' => PaymentTerm::query()->where('code', 'LC-SIGHT')->value('id'), 'shipping_term_id' => ShippingTerm::query()->where('code', 'CIF')->value('id'),
                'delivery_note' => $note, 'terms' => "Prices are valid for the period shown.\nInstallation and training are quoted separately.",
                'tax_percent' => 0, 'sent_at' => $status === 'draft' ? null : now()->subDays(5), 'decided_at' => $status === 'accepted' ? now()->subDays(2) : null,
            ]);
            $quotation->save();

            foreach ($lines as $n => [$code, $qty, $price, $discount]) {
                $item = Item::query()->where('code', $code)->first();
                $quotation->lines()->create([
                    'sort' => $n + 1, 'item_id' => $item->id, 'description' => $item->name, 'qty' => $qty, 'unit_id' => $item->unit_id, 'unit_price' => $price,
                    'discount_percent' => $discount, 'line_total' => 0, 'cost_price' => round($price * 0.8, 2), 'cost_currency_id' => $usd->id,
                ]);
            }

            $totals = QuotationCalculator::totals($quotation->lines->map(fn ($l) => ['qty' => $l->qty, 'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent])->all(), $usd->decimals ?? 2);

            foreach ($quotation->lines()->get()->values() as $n => $line) {
                $line->update(['line_total' => $totals['lines'][$n]]);
            }

            $quotation->update(['subtotal' => $totals['subtotal'], 'tax_amount' => $totals['tax_amount'], 'total' => $totals['total']]);
        }
    }

    private function salesPriceList(Currency $usd): void
    {
        $list = PriceList::query()->firstOrCreate(['code' => 'PL-SALES-USD'], [
            'name' => 'Sample sales price list (USD)', 'type' => 'sales', 'currency_id' => $usd->id,
            'valid_from' => now()->startOfYear()->toDateString(), 'valid_to' => now()->endOfYear()->toDateString(), 'status' => 'draft',
        ]);

        if ($list->wasRecentlyCreated) {
            foreach ([['I-CH-001', 1, '3.4000', 21], ['I-CH-001', 1000, '3.1000', 21], ['I-CH-002', 1, '4.1000', 28], ['I-SP-100', 1, '98000.0000', 70], ['I-SPR-001', 1, '125.0000', 30]] as [$code, $qty, $price, $days]) {
                $item = Item::query()->where('code', $code)->first();
                $list->lines()->create(['item_id' => $item->id, 'unit_id' => $item->unit_id, 'min_qty' => $qty, 'unit_price' => $price, 'lead_time_days' => $days]);
            }

            $list->update(['status' => 'active']);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Sales', 'sort' => 28, 'children' => [
                ['title' => 'Quotations', 'permission' => 'quotations.view', 'path' => '/quotations', 'icon' => 'list', 'sort' => 10],
            ]],
        ];
    }
}
