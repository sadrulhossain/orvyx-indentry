<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Activity */
class ActivityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'subject' => $this->subject,
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead', fn () => $this->lead === null ? null : ['id' => $this->lead->id, 'code' => $this->lead->code, 'title' => $this->lead->title]),
            'buyer_id' => $this->buyer_id,
            'buyer' => $this->whenLoaded('buyer', fn () => $this->buyer === null ? null : ['id' => $this->buyer->id, 'code' => $this->buyer->code, 'name' => $this->buyer->name]),
            'sales_person_id' => $this->sales_person_id,
            'sales_person' => $this->whenLoaded('salesPerson', fn () => $this->salesPerson === null ? null : ['id' => $this->salesPerson->id, 'name' => $this->salesPerson->name]),
            'due_at' => $this->due_at,
            'done_at' => $this->done_at,
            'state' => $this->state(),
            'outcome' => $this->outcome,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
