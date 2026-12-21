<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ItemTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ItemTemplate */
class ItemTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'item_category_id' => $this->item_category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : ['id' => $this->category->id, 'name' => $this->category->name]),
            'default_unit_id' => $this->default_unit_id,
            'default_unit' => $this->whenLoaded('defaultUnit', fn () => $this->defaultUnit === null ? null : ['id' => $this->defaultUnit->id, 'code' => $this->defaultUnit->code]),
            'default_hazard_class_id' => $this->default_hazard_class_id,
            'description' => $this->description,
            'active' => (bool) $this->active,
            'attribute_fields_count' => $this->whenCounted('attributeFields'),
            'items_count' => $this->whenCounted('items'),
            'attribute_fields' => ItemTemplateAttributeResource::collection($this->whenLoaded('attributeFields')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
