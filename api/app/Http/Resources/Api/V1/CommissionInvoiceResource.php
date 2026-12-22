<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CommissionInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CommissionInvoice */
class CommissionInvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'payment_status' => $this->paymentStatus(),
            'overdue' => $this->status === 'issued' && $this->outstanding()->isPositive() && $this->due_date?->lt(today()) === true,
            'editable' => $this->status === 'draft',
            'principal_id' => $this->principal_id, 'principal' => $this->whenLoaded('principal', fn () => $this->principal->name),
            'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => $this->currency->code),
            'invoice_date' => $this->invoice_date->toDateString(), 'due_date' => $this->due_date?->toDateString(),
            'total' => $this->total, 'paid_amount' => $this->paid_amount, 'outstanding' => $this->outstanding()->toScale(2)->toString(),
            'bank' => $this->bank, 'notes' => $this->notes, 'issued_at' => $this->issued_at,
            'lines' => $this->whenLoaded('commissions', fn () => $this->commissions->map(fn ($c) => [
                'id' => $c->id, 'shipment' => $c->shipment?->code, 'order' => $c->order?->code, 'rule_name' => $c->rule_name, 'base_amount' => $c->base_amount,
                'rate_percent' => $c->rate_percent, 'amount' => $c->amount,
            ])->values()),
            'receipts' => $this->whenLoaded('receipts', fn () => MoneyReceiptResource::collection($this->receipts)),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
