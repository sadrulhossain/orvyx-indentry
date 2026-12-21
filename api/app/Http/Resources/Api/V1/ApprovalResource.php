<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Approval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Approval */
class ApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'approvable_type' => $this->approvable_type, 'approvable_id' => $this->approvable_id, 'status' => $this->status,
            'reasons' => $this->reasons, 'request_note' => $this->request_note, 'decision_note' => $this->decision_note,
            'requested_by' => $this->requested_by, 'requester' => $this->whenLoaded('requester', fn () => ['id' => $this->requester->id, 'name' => $this->requester->name]),
            'decided_by' => $this->decided_by, 'decider' => $this->whenLoaded('decider', fn () => $this->decider ? ['id' => $this->decider->id, 'name' => $this->decider->name] : null),
            'decided_at' => $this->decided_at,
            'quotation' => $this->whenLoaded('quotation', fn () => $this->quotation ? [
                'id' => $this->quotation->id, 'label' => $this->quotation->label(), 'total' => $this->quotation->total, 'status' => $this->quotation->status,
                'currency' => $this->quotation->currency?->code, 'buyer' => $this->quotation->buyer?->name,
            ] : null),
            'created_at' => $this->created_at,
        ];
    }
}
