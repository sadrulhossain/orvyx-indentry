<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Item */
class ItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ref = fn (string $relation, string $column) => $this->whenLoaded($relation, fn () => $this->{$relation} === null ? null : ['id' => $this->{$relation}->id, $column => $this->{$relation}->{$column}]);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'item_template_id' => $this->item_template_id,
            'template' => $ref('template', 'name'),
            'item_category_id' => $this->item_category_id,
            'category' => $ref('category', 'name'),
            'principal_id' => $this->principal_id,
            'principal' => $ref('principal', 'name'),
            'unit_id' => $this->unit_id,
            'unit' => $ref('unit', 'code'),
            'hazard_class_id' => $this->hazard_class_id,
            'hazard_class' => $ref('hazardClass', 'name'),
            'packing_type_id' => $this->packing_type_id,
            'warranty_period_id' => $this->warranty_period_id,
            'hs_code' => $this->hs_code,
            'description' => $this->description,
            'specs' => $this->specs ?? (object) [],
            'active' => (bool) $this->active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
