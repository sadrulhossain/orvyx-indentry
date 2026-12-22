<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SpareSupply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SpareSupply */
class SpareSupplyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'serial_record_id' => $this->serial_record_id, 'serial_number' => $this->serial->serial_number,
            'item_id' => $this->item_id, 'item_code' => $this->item->code, 'item_name' => $this->item->name,
            'qty' => $this->qty, 'supplied_on' => $this->supplied_on->toDateString(), 'notes' => $this->notes,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
