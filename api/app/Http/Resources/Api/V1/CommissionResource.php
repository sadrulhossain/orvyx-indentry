<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Commission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Commission */
class CommissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'status' => $this->status, 'accrued_on' => $this->accrued_on->toDateString(),
            'shipment' => $this->whenLoaded('shipment', fn () => ['id' => $this->shipment->id, 'code' => $this->shipment->code]),
            'order' => $this->whenLoaded('order', fn () => ['id' => $this->order->id, 'code' => $this->order->code]),
            'principal' => $this->whenLoaded('principal', fn () => $this->principal->name),
            'sales_person' => $this->whenLoaded('salesPerson', fn () => $this->salesPerson?->name),
            'currency' => $this->whenLoaded('currency', fn () => $this->currency->code),
            'rule_name' => $this->rule_name, 'base_amount' => $this->base_amount, 'rate_percent' => $this->rate_percent, 'amount' => $this->amount,
            'sales_share_percent' => $this->sales_share_percent, 'sales_amount' => $this->sales_amount,
        ];
    }
}
