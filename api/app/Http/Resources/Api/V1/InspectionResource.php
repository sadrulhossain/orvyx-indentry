<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Inspection */
class InspectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'type' => $this->type, 'status' => $this->status, 'result' => $this->result,
            'editable' => $this->status === 'planned',
            'quotation_id' => $this->quotation_id, 'quotation' => $this->whenLoaded('quotation', fn () => $this->quotation ? ['id' => $this->quotation->id, 'label' => $this->quotation->label()] : null),
            'buyer_id' => $this->buyer_id, 'buyer' => $this->whenLoaded('buyer', fn () => ['id' => $this->buyer->id, 'name' => $this->buyer->name]),
            'principal_id' => $this->principal_id, 'principal' => $this->whenLoaded('principal', fn () => $this->principal ? ['id' => $this->principal->id, 'name' => $this->principal->name] : null),
            'buyer_factory_id' => $this->buyer_factory_id, 'factory' => $this->whenLoaded('factory', fn () => $this->factory ? ['id' => $this->factory->id, 'name' => $this->factory->name] : null),
            'inspector_name' => $this->inspector_name, 'scheduled_on' => $this->scheduled_on->toDateString(), 'location' => $this->location,
            'completed_on' => $this->completed_on?->toDateString(), 'findings' => $this->findings, 'notes' => $this->notes,
            'lines' => InspectionLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
