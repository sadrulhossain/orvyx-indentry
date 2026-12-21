<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ItemTemplateAttribute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ItemTemplateAttribute */
class ItemTemplateAttributeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : ['id' => $this->unit->id, 'code' => $this->unit->code]),
            'options' => $this->options,
            'required' => (bool) $this->required,
            'sort' => $this->sort,
        ];
    }
}
