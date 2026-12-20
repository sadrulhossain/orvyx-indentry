<?php

namespace App\Http\Resources\Api\V1;

use App\Models\MasterModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MasterModel */
class MasterRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $spec = config('master_data.lists.'.$this->resource::LIST);
        $out = ['id' => $this->resource->getKey(), 'label' => $this->label()];

        foreach ($spec['columns'] as $column => $def) {
            $out[$column] = $this->{$column};

            if ($def['type'] === 'ref') {
                $related = $this->{$def['ref']['as']};
                $out[$def['ref']['as']] = $related === null ? null : ['id' => $related->id, 'code' => $related->code, 'name' => $related->name ?? null];
            }
        }

        $out['updated_at'] = $this->resource->updated_at;

        return $out;
    }
}
