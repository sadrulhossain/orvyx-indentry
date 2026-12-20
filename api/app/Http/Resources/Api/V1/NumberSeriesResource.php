<?php

namespace App\Http\Resources\Api\V1;

use App\Models\NumberSeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NumberSeries */
class NumberSeriesResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'doc_type' => $this->doc_type,
            'label' => $this->label(),
            'prefix' => $this->prefix,
            'year_reset' => $this->year_reset,
            'padding' => $this->padding,
            'next_number' => $this->next_number,
            'next_preview' => $this->preview(),
            'updated_at' => $this->updated_at,
        ];
    }
}
