<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ApprovalRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ApprovalRule */
class ApprovalRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'document_type' => $this->document_type, 'trigger' => $this->trigger,
            'trigger_label' => config("approvals.triggers.{$this->trigger}.label"), 'threshold' => $this->threshold, 'active' => $this->active,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
