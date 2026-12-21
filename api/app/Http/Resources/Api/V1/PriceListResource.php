<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PriceList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PriceList */
class PriceListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type,
            'principal_id' => $this->principal_id,
            'principal' => $this->whenLoaded('principal', fn () => $this->principal === null ? null : ['id' => $this->principal->id, 'name' => $this->principal->name]),
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => ['id' => $this->currency->id, 'code' => $this->currency->code, 'decimals' => $this->currency->decimals]),
            'valid_from' => $this->valid_from->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'status' => $this->status,
            'current' => $this->isCurrent(),
            'notes' => $this->notes,
            'lines_count' => $this->whenCounted('lines'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
