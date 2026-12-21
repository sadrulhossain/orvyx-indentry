<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Quotation;
use App\Services\ApprovalService;
use App\Services\QuotationMargin;
use App\Support\Licence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Quotation */
class QuotationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ref = fn (string $relation, array $columns) => $this->whenLoaded($relation, fn () => $this->{$relation} === null ? null
            : ['id' => $this->{$relation}->id, ...array_combine($columns, array_map(fn ($c) => $this->{$relation}->{$c}, $columns))]);

        $data = [
            'id' => $this->id,
            'code' => $this->code,
            'revision' => $this->revision,
            'label' => $this->label(),
            'is_current' => $this->is_current,
            'parent_id' => $this->parent_id,
            'buyer_id' => $this->buyer_id,
            'buyer' => $ref('buyer', ['code', 'name']),
            'buyer_factory_id' => $this->buyer_factory_id,
            'principal_id' => $this->principal_id,
            'principal' => $ref('principal', ['code', 'name']),
            'lead_id' => $this->lead_id,
            'lead' => $ref('lead', ['code', 'title']),
            'sales_person_id' => $this->sales_person_id,
            'sales_person' => $ref('salesPerson', ['name']),
            'quote_date' => $this->quote_date->toDateString(),
            'valid_until' => $this->valid_until->toDateString(),
            'currency_id' => $this->currency_id,
            'currency' => $ref('currency', ['code', 'decimals']),
            'payment_term_id' => $this->payment_term_id,
            'shipping_term_id' => $this->shipping_term_id,
            'port_id' => $this->port_id,
            'delivery_note' => $this->delivery_note,
            'terms' => $this->terms,
            'notes' => $this->notes,
            'discount_amount' => $this->discount_amount,
            'tax_percent' => $this->tax_percent,
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->tax_amount,
            'total' => $this->total,
            'status' => $this->status,
            'sent_at' => $this->sent_at,
            'decided_at' => $this->decided_at,
            'editable' => $this->isDraft(),
            'lines_count' => $this->whenCounted('lines'),
            'lines' => QuotationLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];

        if (Gate::allows('viewCost', $this->resource) && $this->relationLoaded('lines')) {
            $data['margin_percent'] = QuotationMargin::overall($this->resource);
        }

        if (Licence::enabled('approvals') && $this->relationLoaded('lines')) {
            $status = ApprovalService::status($this->resource);
            $data['approval'] = [
                'required' => $status['required'], 'reasons' => $status['reasons'], 'state' => $status['state'],
                'request_id' => $status['approval']?->id, 'decision_note' => $status['approval']?->decision_note,
            ];
        }

        return $data;
    }
}
