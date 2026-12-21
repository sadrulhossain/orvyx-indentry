<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move a letter of credit on: accepted by its bank, an amendment asked for, or closed. Expiry is set by the daily command, not by hand. */
class LcStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('letter_of_credit')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['accepted', 'amendment_requested', 'closed'])]];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $lc = $this->route('letter_of_credit');

            if (! $validator->errors()->has('status') && ! in_array($this->input('status'), config("orders.lc_moves.{$lc->status}", []), true)) {
                $validator->errors()->add('status', "A letter of credit that is {$lc->status} cannot be marked {$this->input('status')}.");
            }
        }];
    }
}
