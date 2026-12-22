<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CommissionRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CommissionRule */
class CommissionRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'principal_id' => $this->principal_id, 'principal' => $this->whenLoaded('principal', fn () => $this->principal?->name),
            'item_category_id' => $this->item_category_id, 'category' => $this->whenLoaded('category', fn () => $this->category?->name),
            'rate_percent' => $this->rate_percent, 'sales_share_percent' => $this->sales_share_percent,
            'valid_from' => $this->valid_from?->toDateString(), 'valid_to' => $this->valid_to?->toDateString(), 'active' => $this->active, 'notes' => $this->notes,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
