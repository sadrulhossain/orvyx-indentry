<?php

namespace App\Http\Requests\Api\V1;

use App\Models\SerialRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a serial record; update takes only the fields sent and cannot move it to another line. */
class SerialRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('serial_record') ?? SerialRecord::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $post = $this->isMethod('POST');
        $some = $post ? [] : ['sometimes'];

        return [
            'shipment_line_id' => $post ? ['required', 'integer', 'exists:shipment_lines,id'] : ['prohibited'],
            'serial_number' => [...$some, 'required', 'string', 'max:80'],
            'installation_status' => ['sometimes', Rule::in(SerialRecord::STATUSES)],
            'installed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'installed_by' => ['nullable', 'string', 'max:120'],
            'site' => ['nullable', 'string', 'max:200'],
            'warranty_months' => ['nullable', 'integer', 'between:0,120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
