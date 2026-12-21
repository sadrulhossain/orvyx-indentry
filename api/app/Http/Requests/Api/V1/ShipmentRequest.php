<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST, from an order) and update (PATCH) of a shipment. `lines` (order line, quantity, packages, batch) replaces the lines and can change
 * only before the shipment sails; `documents` is the paper checklist: one with an `id` of this shipment is updated, one without is added, one left out is removed.
 * The quantity of an order line across live shipments cannot pass the ordered quantity plus the letter-of-credit tolerance.
 */
class ShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('shipment') ?? Shipment::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $port = ['nullable', 'integer', Rule::exists('ports', 'id')->whereNull('deleted_at')];

        return [
            'purchase_order_id' => ['nullable', 'integer', Rule::exists('purchase_orders', 'id')->whereNull('deleted_at')],
            'mode' => ['sometimes', Rule::in(array_keys(config('shipments.modes')))],
            'carrier' => ['nullable', 'string', 'max:120'],
            'vessel_or_flight' => ['nullable', 'string', 'max:120'],
            'bl_awb_number' => ['nullable', 'string', 'max:60'],
            'container_numbers' => ['nullable', 'string', 'max:255'],
            'tracking_ref' => ['nullable', 'string', 'max:120'],
            'port_of_loading_id' => $port,
            'port_of_discharge_id' => $port,
            'etd' => ['nullable', 'date_format:Y-m-d'],
            'eta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:etd'],
            'transhipment' => ['sometimes', 'boolean'],
            'gross_weight' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'net_weight' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'volume' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'packages_total' => ['nullable', 'integer', 'between:0,10000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['sometimes', 'array', 'max:200'],
            'lines.*.order_line_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'lt:10000000'],
            'lines.*.packages' => ['nullable', 'integer', 'between:0,10000000'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:60'],
            'lines.*.remark' => ['nullable', 'string', 'max:255'],
            'documents' => ['sometimes', 'array', 'max:50'],
            'documents.*.id' => ['nullable', 'integer'],
            'documents.*.kind' => ['required', Rule::in(array_keys(config('shipments.documents')))],
            'documents.*.reference' => ['nullable', 'string', 'max:120'],
            'documents.*.issued_on' => ['nullable', 'date_format:Y-m-d'],
            'documents.*.required' => ['sometimes', 'boolean'],
            'documents.*.received' => ['sometimes', 'boolean'],
            'documents.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $shipment = $this->route('shipment');
            $order = $shipment instanceof Shipment ? $shipment->order : $this->route('order');

            if ($shipment instanceof Shipment) {
                if (in_array($shipment->status, ['delivered', 'cancelled'], true)) {
                    $validator->errors()->add('status', 'A delivered or cancelled shipment cannot be edited.');

                    return;
                }

                if ($this->has('lines') && ! in_array($shipment->status, ['planned', 'booked'], true)) {
                    $validator->errors()->add('status', 'The lines cannot change once the shipment has sailed.');

                    return;
                }

                $own = $shipment->documents()->pluck('id')->all();

                foreach ((array) $this->input('documents', []) as $i => $doc) {
                    if (! empty($doc['id']) && ! in_array((int) $doc['id'], $own, true)) {
                        $validator->errors()->add("documents.{$i}.id", 'This document is not part of the shipment.');
                    }
                }
            }

            if (! $order instanceof Order) {
                return;
            }

            $poId = $this->input('purchase_order_id');

            if ($poId && ! PurchaseOrder::query()->whereKey($poId)->where('order_id', $order->id)->where('status', '<>', 'cancelled')->exists()) {
                $validator->errors()->add('purchase_order_id', 'This purchase order does not belong to the order, or is cancelled.');
            }

            $this->checkLines($validator, $order, $shipment instanceof Shipment ? $shipment : null);
        }];
    }

    private function checkLines(Validator $validator, Order $order, ?Shipment $shipment): void
    {
        $lines = (array) $this->input('lines', []);

        if ($lines === [] || $validator->errors()->hasAny(array_map(fn ($i) => "lines.{$i}.qty", array_keys($lines)))) {
            return;
        }

        $own = $order->lines()->get()->keyBy('id');
        $tolerance = ShipmentService::tolerance($order);
        $seen = [];

        foreach ($lines as $i => $row) {
            $line = $own->get((int) ($row['order_line_id'] ?? 0));

            if ($line === null) {
                $validator->errors()->add("lines.{$i}.order_line_id", 'This line is not part of the order.');

                continue;
            }

            if (in_array($line->id, $seen, true)) {
                $validator->errors()->add("lines.{$i}.order_line_id", 'This order line is already in the shipment.');

                continue;
            }

            $seen[] = $line->id;
            $total = ShipmentService::committed($line, $shipment?->id)->plus((string) $row['qty']);

            if ($total->isGreaterThan(ShipmentService::upperLimit($line, $tolerance))) {
                $left = ShipmentService::upperLimit($line, $tolerance)->minus(ShipmentService::committed($line, $shipment?->id));
                $validator->errors()->add("lines.{$i}.qty", 'Only '.($left->isNegative() ? '0' : rtrim(rtrim($left->toScale(3)->toString(), '0'), '.')).' of "'.$line->description.'" can still be shipped.');
            }
        }
    }
}
