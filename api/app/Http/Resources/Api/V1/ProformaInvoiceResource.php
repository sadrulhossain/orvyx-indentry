<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProformaInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProformaInvoice */
class ProformaInvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'editable' => $this->status === 'draft',
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => ['id' => $this->order->id, 'code' => $this->order->code, 'buyer' => $this->order->buyer?->name]),
            'pi_date' => $this->pi_date->toDateString(), 'valid_until' => $this->valid_until->toDateString(),
            'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => ['code' => $this->currency->code, 'decimals' => $this->currency->decimals]),
            'payment_term_id' => $this->payment_term_id, 'bank' => $this->bank, 'terms' => $this->terms,
            'discount_amount' => $this->discount_amount, 'tax_percent' => $this->tax_percent, 'subtotal' => $this->subtotal, 'tax_amount' => $this->tax_amount, 'total' => $this->total,
            'issued_at' => $this->issued_at,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'sort' => $l->sort, 'item_id' => $l->item_id, 'description' => $l->description, 'qty' => $l->qty, 'unit_price' => $l->unit_price,
                'discount_percent' => $l->discount_percent, 'line_total' => $l->line_total,
            ])->values()),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
