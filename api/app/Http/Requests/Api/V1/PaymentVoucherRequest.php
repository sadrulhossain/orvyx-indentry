<?php

namespace App\Http\Requests\Api\V1;

use App\Models\PaymentVoucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Record a payout of a sales person's share. */
class PaymentVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PaymentVoucher::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_person_id' => ['required', Rule::exists('sales_persons', 'id')->whereNull('deleted_at')],
            'currency_id' => ['required', Rule::exists('currencies', 'id')],
            'paid_on' => ['sometimes', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'lt:10000000000000'],
            'method' => ['sometimes', Rule::in(array_keys(config('commissions.methods')))],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
