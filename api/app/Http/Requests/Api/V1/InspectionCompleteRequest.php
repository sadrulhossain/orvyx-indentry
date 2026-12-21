<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Record the result of a planned inspection. */
class InspectionCompleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('inspection')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::in(array_keys(config('approvals.inspection_results')))],
            'completed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'findings' => [$this->input('result') === 'passed' ? 'nullable' : 'required', 'string', 'max:5000'],
        ];
    }
}
