<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Quotation;
use App\Services\CurrencyConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
            $data['margin_percent'] = $this->margin();
        }

        return $data;
    }

    /** Margin of the whole quotation (before tax) from the line costs; null unless every priced line has a cost that can be converted. */
    private function margin(): ?string
    {
        $date = $this->quote_date->toDateString();
        $revenue = BigDecimal::zero();
        $cost = BigDecimal::zero();

        foreach ($this->lines as $line) {
            $converted = $line->cost_price === null || $line->cost_currency_id === null ? null
                : CurrencyConverter::convert($line->cost_price, $line->cost_currency_id, $this->currency_id, $date, 6);

            if ($converted === null) {
                return null;
            }

            $revenue = $revenue->plus((string) $line->line_total);
            $cost = $cost->plus(BigDecimal::of($converted)->multipliedBy((string) $line->qty));
        }

        return $revenue->isZero() ? null : $revenue->minus($cost)->multipliedBy(100)->dividedBy($revenue, 1, RoundingMode::HalfUp)->toString();
    }
}
