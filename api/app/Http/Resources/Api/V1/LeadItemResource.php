<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LeadItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LeadItem */
class LeadItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item' => $this->whenLoaded('item', fn () => ['id' => $this->item->id, 'code' => $this->item->code, 'name' => $this->item->name]),
            'qty' => $this->qty,
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : ['id' => $this->unit->id, 'code' => $this->unit->code]),
            'note' => $this->note,
        ];
    }
}
