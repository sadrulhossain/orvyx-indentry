<?php

namespace App\Http\Requests\Api\V1;

use App\Models\PriceList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a price list header. The status moves only through activate and archive. */
class PriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('priceList') ?? PriceList::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $current = $this->route('priceList');

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('price_lists', 'code')->whereNull('deleted_at')->ignore($current)],
            'name' => [...$some, 'required', 'string', 'max:160'],
            'type' => [...$some, 'required', Rule::in(array_keys(config('items.price_list_types')))],
            'principal_id' => ['nullable', 'integer', Rule::exists('principals', 'id')->whereNull('deleted_at')],
            'currency_id' => [...$some, 'required', 'integer', Rule::exists('currencies', 'id')->whereNull('deleted_at')],
            'valid_from' => [...$some, 'required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $current = $this->route('priceList');
            $type = $this->input('type', $current?->type);
            $principal = $this->has('principal_id') ? $this->input('principal_id') : $current?->principal_id;

            if ($type === 'purchase' && $principal === null) {
                $validator->errors()->add('principal_id', 'A purchase price list belongs to a principal.');
            }

            if ($type === 'sales' && $principal !== null) {
                $validator->errors()->add('principal_id', 'A sales price list does not belong to a principal.');
            }

            if ($current !== null && $current->status !== 'draft') {
                $validator->errors()->add('status', 'Only a draft price list can be edited. Duplicate it to make a new version.');
            }

            if ($current !== null && $validator->errors()->isEmpty() && $this->has('valid_to') && $this->input('valid_to') !== null && ! $this->has('valid_from')
                && $current->valid_from->gt($this->input('valid_to'))) {
                $validator->errors()->add('valid_to', 'The end date is before the start date.');
            }
        }];
    }
}
