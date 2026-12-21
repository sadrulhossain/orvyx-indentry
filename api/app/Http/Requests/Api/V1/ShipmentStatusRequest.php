<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Shipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move a shipment on: booked, shipped, arrived or delivered, with the date it happened (today when left out). */
class ShipmentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $shipment = $this->route('shipment');

        return $this->user()?->can($this->input('status') === 'booked' ? 'update' : 'ship', $shipment instanceof Shipment ? $shipment : Shipment::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['booked', 'shipped', 'arrived', 'delivered'])],
            'on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $shipment = $this->route('shipment');

            if (! $validator->errors()->has('status') && ! in_array($this->input('status'), config("shipments.moves.{$shipment->status}", []), true)) {
                $validator->errors()->add('status', "A shipment that is {$shipment->status} cannot be marked {$this->input('status')}.");
            }
        }];
    }
}
