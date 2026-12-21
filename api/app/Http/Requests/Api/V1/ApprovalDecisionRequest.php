<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Approve or reject a pending request; rejecting needs a note so the requester knows what to change. */
class ApprovalDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('decide', $this->route('approval')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => [$this->input('outcome') === 'rejected' ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }
}
