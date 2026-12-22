<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PaymentVoucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentVoucher */
class PaymentVoucherResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'paid_on' => $this->paid_on->toDateString(), 'amount' => $this->amount,
            'sales_person_id' => $this->sales_person_id, 'sales_person' => $this->whenLoaded('salesPerson', fn () => $this->salesPerson->name),
            'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => $this->currency->code),
            'method' => $this->method, 'method_label' => config("commissions.methods.{$this->method}", $this->method), 'reference' => $this->reference, 'notes' => $this->notes,
            'created_at' => $this->created_at,
        ];
    }
}
