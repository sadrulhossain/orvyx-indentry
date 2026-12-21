<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Order;
use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST, from an order) and update (PATCH) of a purchase order. `lines` on update changes the quantity, price, text and delivery
 * time of existing lines by `id`; lines are not added or removed, they come from the order. Only a draft changes.
 */
class PurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('purchase_order') ?? PurchaseOrder::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'principal_id' => [$create ? 'required' : 'sometimes', 'integer', Rule::exists('principals', 'id')->whereNull('deleted_at')],
            'currency_id' => [$create ? 'nullable' : 'sometimes', 'integer', Rule::exists('currencies', 'id')->whereNull('deleted_at')],
            'po_date' => ['sometimes', 'date_format:Y-m-d'],
            'payment_term_id' => $live('payment_terms'),
            'shipping_term_id' => $live('shipping_terms'),
            'terms' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['sometimes', 'array', 'max:200'],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.description' => ['sometimes', 'string', 'max:500'],
            'lines.*.qty' => ['sometimes', 'numeric', 'gt:0', 'lt:10000000'],
            'lines.*.unit_price' => ['sometimes', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.lead_time_days' => ['nullable', 'integer', 'between:0,3650'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $po = $this->route('purchase_order');

            if ($po instanceof PurchaseOrder) {
                if ($po->status !== 'draft') {
                    $validator->errors()->add('status', 'Only a draft purchase order can be edited.');

                    return;
                }

                $own = $po->lines()->pluck('id')->all();

                foreach ((array) $this->input('lines', []) as $i => $line) {
                    if (! in_array((int) ($line['id'] ?? 0), $own, true)) {
                        $validator->errors()->add("lines.{$i}.id", 'This line is not part of the purchase order.');
                    }
                }
            } elseif (! $this->route('order') instanceof Order) {
                $validator->errors()->add('order', 'A purchase order is made from an order.');
            }
        }];
    }
}
