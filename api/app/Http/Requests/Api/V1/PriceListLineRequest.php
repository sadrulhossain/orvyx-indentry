<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A price line: allowed to whoever may update the price list; only a draft list takes changes (403 comes before validation). */
class PriceListLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $list = $this->route('priceList') ?? $this->route('line')?->priceList;

        return $list !== null && ($this->user()?->can('update', $list) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'item_id' => [...$some, 'required', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'min_qty' => ['sometimes', 'numeric', 'gt:0', 'lt:100000000000'],
            'unit_price' => [...$some, 'required', 'numeric', 'gte:0', 'lt:100000000000000'],
            'lead_time_days' => ['nullable', 'integer', 'between:0,3650'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $list = $this->route('priceList') ?? $this->route('line')?->priceList;
            $line = $this->route('line');

            if ($list !== null && $list->status !== 'draft') {
                $validator->errors()->add('status', 'Only a draft price list can be edited. Duplicate it to make a new version.');

                return;
            }

            $item = $this->input('item_id', $line?->item_id);
            $qty = $this->input('min_qty', $line->min_qty ?? 1);

            if ($list !== null && $validator->errors()->isEmpty()
                && $list->lines()->where('item_id', $item)->where('min_qty', $qty)->when($line, fn ($q) => $q->whereKeyNot($line->id))->exists()) {
                $validator->errors()->add('min_qty', 'This item already has a price for this quantity in the list.');
            }
        }];
    }
}
