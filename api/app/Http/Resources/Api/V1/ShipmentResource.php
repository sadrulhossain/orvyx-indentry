<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Shipment */
class ShipmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'overdue' => $this->isOverdue(),
            'editable' => in_array($this->status, ['planned', 'booked', 'shipped', 'arrived'], true),
            'lines_editable' => in_array($this->status, ['planned', 'booked'], true),
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => ['id' => $this->order->id, 'code' => $this->order->code, 'buyer' => $this->order->buyer?->name]),
            'purchase_order_id' => $this->purchase_order_id,
            'purchase_order' => $this->whenLoaded('purchaseOrder', fn () => $this->purchaseOrder ? ['id' => $this->purchaseOrder->id, 'code' => $this->purchaseOrder->code] : null),
            'mode' => $this->mode, 'carrier' => $this->carrier, 'vessel_or_flight' => $this->vessel_or_flight, 'bl_awb_number' => $this->bl_awb_number,
            'container_numbers' => $this->container_numbers, 'tracking_ref' => $this->tracking_ref,
            'port_of_loading_id' => $this->port_of_loading_id, 'port_of_discharge_id' => $this->port_of_discharge_id,
            'port_of_loading' => $this->whenLoaded('portOfLoading', fn () => $this->portOfLoading?->name),
            'port_of_discharge' => $this->whenLoaded('portOfDischarge', fn () => $this->portOfDischarge?->name),
            'etd' => $this->etd?->toDateString(), 'eta' => $this->eta?->toDateString(), 'shipped_on' => $this->shipped_on?->toDateString(),
            'arrived_on' => $this->arrived_on?->toDateString(), 'delivered_on' => $this->delivered_on?->toDateString(),
            'transhipment' => $this->transhipment, 'gross_weight' => $this->gross_weight, 'net_weight' => $this->net_weight, 'volume' => $this->volume, 'packages_total' => $this->packages_total,
            'notes' => $this->notes,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'order_line_id' => $l->order_line_id, 'description' => $l->orderLine->description, 'unit' => $l->orderLine->unit?->code, 'ordered' => $l->orderLine->qty,
                'remaining' => ShipmentService::remaining($l->orderLine, $this->id)->toScale(3)->toString(),
                'qty' => $l->qty, 'packages' => $l->packages, 'batch_no' => $l->batch_no, 'remark' => $l->remark,
            ])->values()),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($d) => [
                'id' => $d->id, 'kind' => $d->kind, 'label' => config("shipments.documents.{$d->kind}.0", $d->kind), 'reference' => $d->reference, 'issued_on' => $d->issued_on?->toDateString(),
                'required' => $d->required, 'received' => $d->received, 'notes' => $d->notes,
            ])->values()),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
