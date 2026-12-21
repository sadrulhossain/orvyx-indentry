<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Ask for a suggested price and cost of an item (allowed to whoever may create or edit quotations). */
class QuotationSuggestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->can('create', Quotation::class) || $user?->checkPermissionTo('quotations.update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'currency_id' => ['required', 'integer', Rule::exists('currencies', 'id')->whereNull('deleted_at')],
            'qty' => ['sometimes', 'numeric', 'gt:0', 'lt:10000000'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'principal_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
