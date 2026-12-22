<?php

namespace App\Http\Requests\Api\V1;

use App\Models\MoneyReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Record money received against an issued commission invoice. */
class MoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MoneyReceipt::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'received_on' => ['sometimes', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'lt:10000000000000'],
            'method' => ['sometimes', Rule::in(array_keys(config('commissions.methods')))],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
