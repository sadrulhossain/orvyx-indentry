<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ShipmentBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ShipmentBatch */
class ShipmentBatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = $this->line;

        return [
            'id' => $this->id, 'shipment_line_id' => $this->shipment_line_id, 'shipment_id' => $line->shipment_id, 'shipment_code' => $line->shipment->code,
            'item_code' => $line->orderLine->item->code ?? null, 'item_name' => $line->orderLine->item->name ?? null,
            'batch_no' => $this->batch_no, 'qty' => $this->qty, 'mfg_date' => $this->mfg_date?->toDateString(), 'expiry_date' => $this->expiry_date?->toDateString(),
            'expired' => $this->expiry_date !== null && $this->expiry_date->lt(today()), 'notes' => $this->notes,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
