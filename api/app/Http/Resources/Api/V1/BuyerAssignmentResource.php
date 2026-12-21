<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BuyerAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BuyerAssignment */
class BuyerAssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sales_person' => $this->whenLoaded('salesPerson', fn () => ['id' => $this->salesPerson->id, 'name' => $this->salesPerson->name]),
            'assigned_on' => $this->assigned_on->toDateString(),
            'ended_on' => $this->ended_on?->toDateString(),
            'reason' => $this->reason,
            'assigned_by' => $this->whenLoaded('assignedBy', fn () => $this->assignedBy?->name),
            'current' => $this->ended_on === null,
        ];
    }
}
