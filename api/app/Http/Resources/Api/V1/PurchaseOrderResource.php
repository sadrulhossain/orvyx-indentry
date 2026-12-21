<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseOrder */
class PurchaseOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'editable' => $this->status === 'draft',
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => ['id' => $this->order->id, 'code' => $this->order->code, 'buyer' => $this->order->buyer?->name, 'total' => $this->order->total, 'currency' => $this->order->currency?->code]),
            'principal_id' => $this->principal_id, 'principal' => $this->whenLoaded('principal', fn () => ['id' => $this->principal->id, 'code' => $this->principal->code, 'name' => $this->principal->name]),
            'po_date' => $this->po_date->toDateString(),
            'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => ['code' => $this->currency->code, 'decimals' => $this->currency->decimals]),
            'payment_term_id' => $this->payment_term_id, 'shipping_term_id' => $this->shipping_term_id, 'terms' => $this->terms, 'notes' => $this->notes,
            'total' => $this->total, 'issued_at' => $this->issued_at, 'acknowledged_at' => $this->acknowledged_at,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'sort' => $l->sort, 'item_id' => $l->item_id, 'description' => $l->description, 'qty' => $l->qty, 'unit_id' => $l->unit_id,
                'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'lead_time_days' => $l->lead_time_days,
            ])->values()),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
