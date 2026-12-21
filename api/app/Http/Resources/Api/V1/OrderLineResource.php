<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Models\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin OrderLine */
class OrderLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = [
            'id' => $this->id, 'sort' => $this->sort, 'item_id' => $this->item_id,
            'item' => $this->whenLoaded('item', fn () => $this->item === null ? null : ['id' => $this->item->id, 'code' => $this->item->code]),
            'description' => $this->description, 'qty' => $this->qty, 'qty_shipped' => $this->qty_shipped, 'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : ['id' => $this->unit->id, 'code' => $this->unit->code]),
            'unit_price' => $this->unit_price, 'discount_percent' => $this->discount_percent, 'line_total' => $this->line_total, 'lead_time_days' => $this->lead_time_days,
        ];

        if (Gate::allows('viewCost', Order::class)) {
            $line['cost_price'] = $this->cost_price;
            $line['cost_currency_id'] = $this->cost_currency_id;
        }

        return $line;
    }
}
