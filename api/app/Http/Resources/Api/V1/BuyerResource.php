<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Buyer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Buyer */
class BuyerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $assignment = $this->relationLoaded('currentAssignment') ? $this->currentAssignment : null;
        $primary = $this->relationLoaded('contacts') ? $this->contacts->firstWhere('is_primary', true) : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'buyer_category_id' => $this->buyer_category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : ['id' => $this->category->id, 'name' => $this->category->name]),
            'country_id' => $this->country_id,
            'country' => $this->whenLoaded('country', fn () => $this->country === null ? null : ['id' => $this->country->id, 'code' => $this->country->code, 'name' => $this->country->name]),
            'address' => $this->address,
            'status' => $this->status,
            'notes' => $this->notes,
            'sales_person' => $assignment === null ? null : ['id' => $assignment->salesPerson->id, 'name' => $assignment->salesPerson->name, 'since' => $assignment->assigned_on->toDateString()],
            'primary_contact' => $primary === null ? null : ['name' => $primary->name, 'phone' => $primary->phone, 'email' => $primary->email],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
