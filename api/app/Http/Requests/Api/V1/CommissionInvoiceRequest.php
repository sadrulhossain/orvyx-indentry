<?php

namespace App\Http\Requests\Api\V1;

use App\Models\CommissionInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PATCH) of a commission invoice. Creating names a principal and currency and takes their open commission
 * (all of it, or only `commission_ids`); updating changes the dates and notes of a draft.
 */
class CommissionInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('commission_invoice') ?? CommissionInvoice::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $post = $this->isMethod('POST');

        return [
            'principal_id' => $post ? ['required', Rule::exists('principals', 'id')->whereNull('deleted_at')] : ['prohibited'],
            'currency_id' => $post ? ['required', Rule::exists('currencies', 'id')] : ['prohibited'],
            'commission_ids' => $post ? ['sometimes', 'array', 'min:1'] : ['prohibited'],
            'commission_ids.*' => ['integer', 'distinct'],
            'invoice_date' => ['sometimes', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
