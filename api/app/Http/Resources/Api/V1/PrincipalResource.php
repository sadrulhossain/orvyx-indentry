<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Principal;
use App\Support\Expiry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Principal */
class PrincipalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $primary = $this->relationLoaded('contacts') ? $this->contacts->firstWhere('is_primary', true) : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'country_id' => $this->country_id,
            'country' => $this->whenLoaded('country', fn () => $this->country === null ? null : ['id' => $this->country->id, 'code' => $this->country->code, 'name' => $this->country->name]),
            'address' => $this->address,
            'rating' => $this->rating,
            'status' => $this->status,
            'pi_required' => $this->pi_required,
            'default_pi_format' => $this->default_pi_format,
            'pi_header_set' => $this->pi_header_image !== null,
            'pi_signature_set' => $this->pi_signature_image !== null,
            'bb_permission_number' => $this->bb_permission_number,
            'bb_permission_expires_on' => $this->bb_permission_expires_on?->toDateString(),
            'bb_permission_expiry' => Expiry::status($this->bb_permission_expires_on),
            'notes' => $this->notes,
            'primary_contact' => $primary === null ? null : ['name' => $primary->name, 'phone' => $primary->phone, 'email' => $primary->email],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
