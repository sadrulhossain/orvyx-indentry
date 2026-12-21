<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Lead */
class LeadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'buyer_id' => $this->buyer_id,
            'buyer' => $this->whenLoaded('buyer', fn () => $this->buyer === null ? null : ['id' => $this->buyer->id, 'code' => $this->buyer->code, 'name' => $this->buyer->name]),
            'company_name' => $this->company_name,
            'contact_name' => $this->contact_name,
            'phone' => $this->phone,
            'email' => $this->email,
            'source' => $this->source,
            'sales_person_id' => $this->sales_person_id,
            'sales_person' => $this->whenLoaded('salesPerson', fn () => $this->salesPerson === null ? null : ['id' => $this->salesPerson->id, 'name' => $this->salesPerson->name]),
            'stage' => $this->stage,
            'expected_value' => $this->expected_value,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency === null ? null : ['id' => $this->currency->id, 'code' => $this->currency->code]),
            'expected_close_on' => $this->expected_close_on?->toDateString(),
            'lost_reason' => $this->lost_reason,
            'notes' => $this->notes,
            'converted_at' => $this->converted_at,
            'closed' => $this->isClosed(),
            'overdue_follow_up' => $this->when($this->resource->getAttribute('overdue_count') !== null, fn () => (int) $this->resource->getAttribute('overdue_count') > 0),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
