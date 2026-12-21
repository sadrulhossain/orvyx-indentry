<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Services\OrderDocuments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ref = fn (string $relation, array $columns) => $this->whenLoaded($relation, fn () => $this->{$relation} === null ? null
            : ['id' => $this->{$relation}->id, ...array_combine($columns, array_map(fn ($c) => $this->{$relation}->{$c}, $columns))]);

        $data = [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'editable' => $this->isEditable(),
            'quotation_id' => $this->quotation_id, 'quotation' => $this->whenLoaded('quotation', fn () => $this->quotation === null ? null : ['id' => $this->quotation->id, 'label' => $this->quotation->label()]),
            'buyer_id' => $this->buyer_id, 'buyer' => $ref('buyer', ['code', 'name']), 'buyer_factory_id' => $this->buyer_factory_id,
            'principal_id' => $this->principal_id, 'principal' => $ref('principal', ['code', 'name']),
            'sales_person_id' => $this->sales_person_id, 'sales_person' => $ref('salesPerson', ['name']),
            'order_date' => $this->order_date->toDateString(), 'buyer_po_ref' => $this->buyer_po_ref,
            'currency_id' => $this->currency_id, 'currency' => $ref('currency', ['code', 'decimals']),
            'payment_term_id' => $this->payment_term_id, 'payment_term' => $ref('paymentTerm', ['code', 'name']),
            'shipping_term_id' => $this->shipping_term_id, 'port_id' => $this->port_id,
            'delivery_note' => $this->delivery_note, 'terms' => $this->terms, 'notes' => $this->notes,
            'discount_amount' => $this->discount_amount, 'tax_percent' => $this->tax_percent, 'subtotal' => $this->subtotal, 'tax_amount' => $this->tax_amount, 'total' => $this->total,
            'confirmed_at' => $this->confirmed_at,
            'lines_count' => $this->whenCounted('lines'),
            'lines' => OrderLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];

        if ($this->relationLoaded('lettersOfCredit')) {
            $data['needs_lc'] = OrderDocuments::requiresLc($this->resource);
            $data['lc_ready'] = $this->lettersOfCredit->contains(fn ($lc) => in_array($lc->status, config('orders.lc_usable'), true));
            $data['letters_of_credit'] = $this->lettersOfCredit->map(fn ($lc) => ['id' => $lc->id, 'lc_number' => $lc->lc_number, 'status' => $lc->status, 'expiry_date' => $lc->expiry_date->toDateString()])->values();
        }

        if ($this->relationLoaded('proformaInvoices')) {
            $data['proforma_invoices'] = $this->proformaInvoices->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'status' => $p->status, 'total' => $p->total])->values();
        }

        if ($this->relationLoaded('shipments')) {
            $data['shipments'] = $this->shipments->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'status' => $s->status, 'eta' => $s->eta?->toDateString()])->values();
        }

        if ($this->relationLoaded('purchaseOrders')) {
            $data['purchase_orders'] = $this->purchaseOrders->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'status' => $p->status, 'total' => $p->total,
                'currency' => $p->currency?->code, 'principal' => $p->principal?->name])->values();
        }

        return $data;
    }
}
