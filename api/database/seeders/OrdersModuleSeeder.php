<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Order;
use App\Models\PaymentTerm;
use App\Models\Principal;
use App\Models\ProformaInvoice;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Services\NumberSeriesService;
use App\Services\OrderDocuments;
use App\Services\QuotationCalculator;

/**
 * A sample order made from the accepted sample quotation, with a proforma invoice, a purchase order and a letter of credit (dummy data only).
 * Found by the quotation link, so re-seeding never duplicates. Needs the quotations module.
 */
class OrdersModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new QuotationsModuleSeeder)->run();

        $quotation = Quotation::query()->where('delivery_note', 'Sample quotation 3 (accepted)')->with('lines')->first();

        if ($quotation === null || Order::query()->where('quotation_id', $quotation->id)->exists()) {
            return;
        }

        $numbers = app(NumberSeriesService::class);
        $order = new Order;
        $order->forceFill(['code' => $numbers->issue('order'), 'status' => 'confirmed', 'order_date' => today()->subDays(2)->toDateString(), 'quotation_id' => $quotation->id, 'confirmed_at' => now()->subDay(),
            'buyer_po_ref' => 'SAMPLE-PO-001'])
            ->fill($quotation->only(['buyer_id', 'buyer_factory_id', 'principal_id', 'sales_person_id', 'currency_id', 'payment_term_id', 'shipping_term_id', 'port_id', 'delivery_note', 'terms',
                'discount_amount', 'tax_percent', 'subtotal', 'tax_amount', 'total']))->save();
        $order->update(['payment_term_id' => PaymentTerm::query()->where('code', 'LC-SIGHT')->value('id') ?? $order->payment_term_id]);

        foreach ($quotation->lines as $line) {
            $order->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total', 'lead_time_days', 'cost_price', 'cost_currency_id']));
        }

        $currency = Currency::query()->findOrFail($order->currency_id);

        $order->lettersOfCredit()->create([
            'lc_number' => 'SAMPLE-LC-0001', 'issuing_bank' => 'Sample Bank Ltd', 'advising_bank' => 'Demo Advising Bank', 'amount' => $order->total, 'currency_id' => $order->currency_id,
            'issue_date' => today()->subDay()->toDateString(), 'expiry_date' => today()->addDays(60)->toDateString(), 'latest_shipment_date' => today()->addDays(45)->toDateString(),
            'tolerance_percent' => 5, 'status' => 'accepted',
        ]);

        $pi = new ProformaInvoice;
        $pi->forceFill(['code' => $numbers->issue('proforma_invoice'), 'order_id' => $order->id, 'status' => 'issued', 'pi_date' => today()->subDay()->toDateString(), 'valid_until' => today()->addDays(29)->toDateString(),
            'payment_term_id' => $order->payment_term_id, 'terms' => $order->terms, 'issued_at' => now()->subDay(), 'bank' => OrderDocuments::bankFor($currency->code)]);
        OrderDocuments::fillProforma($order, $pi);

        $po = new PurchaseOrder;
        $po->forceFill(['code' => $numbers->issue('purchase_order'), 'order_id' => $order->id, 'principal_id' => $order->principal_id ?? Principal::query()->orderBy('id')->value('id'), 'status' => 'issued',
            'po_date' => today()->toDateString(), 'currency_id' => $order->currency_id, 'shipping_term_id' => $order->shipping_term_id, 'issued_at' => now()])->save();

        foreach ($order->lines()->get() as $line) {
            $po->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'lead_time_days']) + ['order_line_id' => $line->id, 'unit_price' => $line->cost_price ?? 0, 'line_total' => 0]);
        }

        $totals = QuotationCalculator::totals($po->lines()->get()->map(fn ($l) => ['qty' => $l->qty, 'unit_price' => $l->unit_price, 'discount_percent' => 0])->all(), (int) ($currency->decimals ?? 2));

        foreach ($po->lines()->get()->values() as $i => $line) {
            $line->update(['line_total' => $totals['lines'][$i]]);
        }

        $po->update(['total' => $totals['total']]);
        $order->update(['status' => 'in_progress']);
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Orders', 'sort' => 30, 'children' => [
                ['title' => 'Orders', 'permission' => 'orders.view', 'path' => '/orders', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Proforma invoices', 'permission' => 'proforma_invoices.view', 'path' => '/proforma-invoices', 'icon' => 'file-text', 'sort' => 20],
                ['title' => 'Purchase orders', 'permission' => 'purchase_orders.view', 'path' => '/purchase-orders', 'icon' => 'file-text', 'sort' => 30],
                ['title' => 'Letters of credit', 'permission' => 'letters_of_credit.view', 'path' => '/letters-of-credit', 'icon' => 'file-text', 'sort' => 40],
            ]],
        ];
    }
}
