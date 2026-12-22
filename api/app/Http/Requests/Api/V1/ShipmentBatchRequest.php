<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ShipmentBatch;
use Illuminate\Foundation\Http\FormRequest;

/** Create (POST) and update (PATCH) of a batch; update takes only the fields sent and cannot move it to another line. */
class ShipmentBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('shipment_batch') ?? ShipmentBatch::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $post = $this->isMethod('POST');
        $some = $post ? [] : ['sometimes'];

        return [
            'shipment_line_id' => $post ? ['required', 'integer', 'exists:shipment_lines,id'] : ['prohibited'],
            'batch_no' => [...$some, 'required', 'string', 'max:60'],
            'qty' => [...$some, 'required', 'numeric', 'gt:0', 'max:99999999999'],
            'mfg_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:mfg_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
