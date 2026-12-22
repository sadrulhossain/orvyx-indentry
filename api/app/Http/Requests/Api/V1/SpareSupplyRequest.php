<?php

namespace App\Http\Requests\Api\V1;

use App\Models\SpareSupply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a spare supplied for a unit; update cannot move it to another unit. */
class SpareSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('spare_supply') ?? SpareSupply::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $post = $this->isMethod('POST');
        $some = $post ? [] : ['sometimes'];

        return [
            'serial_record_id' => $post ? ['required', 'integer', Rule::exists('serial_records', 'id')->whereNull('deleted_at')] : ['prohibited'],
            'item_id' => [...$some, 'required', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'qty' => [...$some, 'required', 'numeric', 'gt:0', 'max:99999999999'],
            'supplied_on' => [...$some, 'required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
