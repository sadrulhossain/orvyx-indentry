<?php

namespace App\Http\Requests\Api\V1;

use App\Models\BuyerFactory;
use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PATCH) of a quotation with its lines. When `lines` is sent it replaces the lines: a line with an `id` of this
 * quotation is updated, one without is added, one left out is removed. Only a draft changes. The code, status and totals are not set here.
 */
class QuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('quotation') ?? Quotation::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'buyer_id' => [...$some, 'required', 'integer', Rule::exists('buyers', 'id')->whereNull('deleted_at')],
            'buyer_factory_id' => $live('buyer_factories'),
            'principal_id' => $live('principals'),
            'lead_id' => $live('leads'),
            'sales_person_id' => $live('sales_persons'),
            'quote_date' => ['sometimes', 'date_format:Y-m-d'],
            'valid_until' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:quote_date'],
            'currency_id' => [...$some, 'required', 'integer', Rule::exists('currencies', 'id')->whereNull('deleted_at')],
            'payment_term_id' => $live('payment_terms'),
            'shipping_term_id' => $live('shipping_terms'),
            'port_id' => $live('ports'),
            'delivery_note' => ['nullable', 'string', 'max:255'],
            'terms' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount_amount' => ['sometimes', 'numeric', 'gte:0', 'lt:1000000000000000'],
            'tax_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'lines' => ['sometimes', 'array', 'max:200'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.item_id' => $live('items'),
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'lt:10000000'],
            'lines.*.unit_id' => $live('units'),
            'lines.*.unit_price' => ['required', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.lead_time_days' => ['nullable', 'integer', 'between:0,3650'],
            'lines.*.cost_price' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.cost_currency_id' => $live('currencies'),
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $current = $this->route('quotation');

            if ($current !== null && ! $current->isDraft()) {
                $validator->errors()->add('status', 'Only a draft quotation can be edited. Revise it to make changes.');

                return;
            }

            $buyer = $this->input('buyer_id', $current?->buyer_id);
            $factory = $this->input('buyer_factory_id');

            if ($factory !== null && ! BuyerFactory::query()->whereKey($factory)->where('buyer_id', $buyer)->exists()) {
                $validator->errors()->add('buyer_factory_id', 'This factory does not belong to the buyer.');
            }

            if ($current !== null) {
                $own = $current->lines()->pluck('id')->all();

                foreach ((array) $this->input('lines', []) as $i => $line) {
                    if (! empty($line['id']) && ! in_array((int) $line['id'], $own, true)) {
                        $validator->errors()->add("lines.{$i}.id", 'This line is not part of the quotation.');
                    }
                }
            }
        }];
    }
}
