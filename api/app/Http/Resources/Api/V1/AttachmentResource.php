<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Attachment;
use App\Support\Expiry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attachment */
class AttachmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'expires_on' => $this->expires_on?->toDateString(),
            'expiry' => Expiry::status($this->expires_on),
            'mime' => $this->mime,
            'size' => $this->size,
            'created_at' => $this->created_at,
        ];
    }
}
