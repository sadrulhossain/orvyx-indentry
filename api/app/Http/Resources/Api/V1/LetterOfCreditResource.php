<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LetterOfCredit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LetterOfCredit */
class LetterOfCreditResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'lc_number' => $this->lc_number, 'status' => $this->status, 'editable' => $this->status === 'received',
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => ['id' => $this->order->id, 'code' => $this->order->code, 'buyer' => $this->order->buyer?->name]),
            'issuing_bank' => $this->issuing_bank, 'advising_bank' => $this->advising_bank, 'amount' => $this->amount,
            'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => ['code' => $this->currency->code, 'decimals' => $this->currency->decimals]),
            'issue_date' => $this->issue_date->toDateString(), 'expiry_date' => $this->expiry_date->toDateString(), 'latest_shipment_date' => $this->latest_shipment_date?->toDateString(),
            'days_to_expiry' => in_array($this->status, ['expired', 'closed'], true) ? null : (int) today()->diffInDays($this->expiry_date, false),
            'tolerance_percent' => $this->tolerance_percent, 'partial_shipment_allowed' => $this->partial_shipment_allowed, 'transshipment_allowed' => $this->transshipment_allowed,
            'notes' => $this->notes,
            'amendments' => $this->whenLoaded('amendments', fn () => $this->amendments->map(fn ($a) => [
                'id' => $a->id, 'amendment_no' => $a->amendment_no, 'amended_on' => $a->amended_on->toDateString(), 'description' => $a->description,
                'new_amount' => $a->new_amount, 'new_expiry_date' => $a->new_expiry_date?->toDateString(), 'new_latest_shipment_date' => $a->new_latest_shipment_date?->toDateString(),
            ])->values()),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
