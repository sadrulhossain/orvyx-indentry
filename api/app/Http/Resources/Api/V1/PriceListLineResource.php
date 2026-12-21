<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PriceListItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PriceListItem */
class PriceListLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item' => $this->whenLoaded('item', fn () => ['id' => $this->item->id, 'code' => $this->item->code, 'name' => $this->item->name]),
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : ['id' => $this->unit->id, 'code' => $this->unit->code]),
            'min_qty' => $this->min_qty,
            'unit_price' => $this->unit_price,
            'lead_time_days' => $this->lead_time_days,
            'notes' => $this->notes,
            'price_list' => $this->whenLoaded('priceList', fn () => ['id' => $this->priceList->id, 'code' => $this->priceList->code, 'name' => $this->priceList->name, 'type' => $this->priceList->type,
                'currency' => $this->priceList->currency?->code, 'principal' => $this->priceList->principal?->name, 'valid_to' => $this->priceList->valid_to?->toDateString()]),
        ];
    }
}
