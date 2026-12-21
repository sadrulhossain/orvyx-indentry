<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move a lead to another stage; losing a lead needs a reason. */
class LeadStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('lead')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::in(array_keys(config('crm.lead_stages')))],
            'lost_reason' => [Rule::requiredIf($this->input('stage') === 'lost'), 'nullable', 'string', 'max:255'],
        ];
    }
}
