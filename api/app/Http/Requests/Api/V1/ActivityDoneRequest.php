<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** Mark an activity done, with an outcome, and optionally plan the follow-up. */
class ActivityDoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('activity')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['nullable', 'string', 'max:2000'],
            'follow_up_at' => ['nullable', 'date', 'after:now'],
            'follow_up_subject' => ['nullable', 'string', 'max:200'],
        ];
    }
}
