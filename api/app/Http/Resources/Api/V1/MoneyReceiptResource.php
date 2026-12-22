<?php

namespace App\Http\Resources\Api\V1;

use App\Models\MoneyReceipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MoneyReceipt */
class MoneyReceiptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'received_on' => $this->received_on->toDateString(), 'amount' => $this->amount,
            'method' => $this->method, 'method_label' => config("commissions.methods.{$this->method}", $this->method), 'reference' => $this->reference, 'notes' => $this->notes,
            'commission_invoice_id' => $this->commission_invoice_id,
            'invoice' => $this->whenLoaded('invoice', fn () => ['id' => $this->invoice->id, 'code' => $this->invoice->code, 'currency' => $this->invoice->currency?->code, 'principal' => $this->invoice->principal?->name]),
            'created_at' => $this->created_at,
        ];
    }
}
