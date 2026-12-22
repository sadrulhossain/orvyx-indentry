<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SerialRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SerialRecord */
class SerialRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = $this->line;

        return [
            'id' => $this->id, 'shipment_line_id' => $this->shipment_line_id, 'shipment_id' => $line->shipment_id, 'shipment_code' => $line->shipment->code,
            'item_code' => $line->orderLine->item->code ?? null, 'item_name' => $line->orderLine->item->name ?? null,
            'serial_number' => $this->serial_number, 'installation_status' => $this->installation_status,
            'installed_on' => $this->installed_on?->toDateString(), 'installed_by' => $this->installed_by, 'site' => $this->site,
            'warranty_months' => $this->warranty_months, 'warranty_starts_on' => $this->warrantyStart()?->toDateString(), 'warranty_ends_on' => $this->warrantyEnd()?->toDateString(),
            'warranty_status' => $this->warrantyStatus(), 'notes' => $this->notes,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
