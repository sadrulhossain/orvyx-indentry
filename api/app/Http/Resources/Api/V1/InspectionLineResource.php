<?php

namespace App\Http\Resources\Api\V1;

use App\Models\InspectionLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InspectionLine */
class InspectionLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'description' => $this->description, 'qty_inspected' => $this->qty_inspected, 'qty_accepted' => $this->qty_accepted,
            'qty_rejected' => $this->qty_rejected, 'remark' => $this->remark,
        ];
    }
}
