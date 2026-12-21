<?php

namespace App\Http\Resources\Api\V1;

use App\Models\QuotationLine;
use App\Services\CurrencyConverter;
use App\Services\QuotationCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin QuotationLine */
class QuotationLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = [
            'id' => $this->id,
            'sort' => $this->sort,
            'item_id' => $this->item_id,
            'item' => $this->whenLoaded('item', fn () => $this->item === null ? null : ['id' => $this->item->id, 'code' => $this->item->code]),
            'description' => $this->description,
            'qty' => $this->qty,
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : ['id' => $this->unit->id, 'code' => $this->unit->code]),
            'unit_price' => $this->unit_price,
            'discount_percent' => $this->discount_percent,
            'line_total' => $this->line_total,
            'lead_time_days' => $this->lead_time_days,
        ];

        if (Gate::allows('viewCost', $this->quotation)) {
            $line['cost_price'] = $this->cost_price;
            $line['cost_currency_id'] = $this->cost_currency_id;
            $line['margin_percent'] = $this->margin();
        }

        return $line;
    }

    /** Margin of one unit, in the quotation's currency; null when there is no cost or no rate. */
    private function margin(): ?string
    {
        $quotation = $this->quotation;

        if ($this->cost_price === null || $this->cost_currency_id === null) {
            return null;
        }

        $cost = CurrencyConverter::convert($this->cost_price, $this->cost_currency_id, $quotation->currency_id, $quotation->quote_date->toDateString(), 6);
        $net = QuotationCalculator::lineTotal(1, $this->unit_price, $this->discount_percent, 6)->toString();

        return $cost === null ? null : QuotationCalculator::marginPercent($net, $cost);
    }
}
