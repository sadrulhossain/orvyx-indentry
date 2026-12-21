<?php

namespace App\Services;

use App\Models\Item;
use App\Models\PriceListItem;
use Illuminate\Database\Eloquent\Builder;

/** Suggests a selling price (from the current sales price list) and an internal cost (from the principal's purchase list) for an item. */
final class QuotationPricing
{
    /** @return array{unit_price: ?string, cost_price: ?string, cost_currency_id: ?int, lead_time_days: ?int, unit_id: ?int, description: string} */
    public static function suggest(Item $item, string $qty, int $currencyId, string $date, ?int $principalId = null): array
    {
        $sales = self::line($item, 'sales', $qty, $date, fn (Builder $q) => $q->where('currency_id', $currencyId));
        $purchase = self::line($item, 'purchase', $qty, $date, fn (Builder $q) => $q->where('principal_id', $principalId ?? $item->principal_id));

        return [
            'unit_price' => $sales === null ? null : (string) $sales->unit_price,
            'cost_price' => $purchase === null ? null : (string) $purchase->unit_price,
            'cost_currency_id' => $purchase?->priceList->currency_id,
            'lead_time_days' => $sales->lead_time_days ?? $purchase?->lead_time_days,
            'unit_id' => $item->unit_id,
            'description' => $item->name,
        ];
    }

    /** The best tier (highest min_qty not above the quantity) of the item in an active list that covers the date. */
    private static function line(Item $item, string $type, string $qty, string $date, callable $scope): ?PriceListItem
    {
        return PriceListItem::query()
            ->where('item_id', $item->id)->where('min_qty', '<=', $qty)
            ->whereHas('priceList', fn (Builder $q) => $scope($q->where('type', $type)->where('status', 'active')->whereDate('valid_from', '<=', $date)
                ->where(fn (Builder $d) => $d->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date))))
            ->with('priceList')->orderByDesc('min_qty')->first();
    }
}
