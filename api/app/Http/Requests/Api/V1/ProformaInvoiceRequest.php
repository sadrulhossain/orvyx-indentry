<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ProformaInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Update of a draft proforma invoice: its dates, payment term and terms. The lines and figures come from the order. */
class ProformaInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('proforma_invoice')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pi_date' => ['sometimes', 'date_format:Y-m-d'],
            'valid_until' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:pi_date'],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->whereNull('deleted_at')],
            'terms' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $pi = $this->route('proforma_invoice');

            if ($pi instanceof ProformaInvoice && $pi->status !== 'draft') {
                $validator->errors()->add('status', 'Only a draft proforma invoice can be edited.');
            }
        }];
    }
}
