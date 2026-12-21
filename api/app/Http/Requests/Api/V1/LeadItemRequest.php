<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An item a lead asks for: allowed to whoever may update the lead (403 comes before validation). */
class LeadItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = $this->route('lead') ?? $this->route('leadItem')?->lead;

        return $lead !== null && ($this->user()?->can('update', $lead) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $lead = $this->route('lead') ?? $this->route('leadItem')?->lead;

        return [
            'item_id' => [...$some, 'required', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at'),
                Rule::unique('lead_items', 'item_id')->where('lead_id', $lead?->id)->ignore($this->route('leadItem'))],
            'qty' => ['nullable', 'numeric', 'gt:0', 'lt:100000000000'],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
