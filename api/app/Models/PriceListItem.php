<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One price of an item in a list, from `min_qty` upwards. */
#[Fillable(['item_id', 'unit_id', 'min_qty', 'unit_price', 'lead_time_days', 'notes'])]
class PriceListItem extends Model
{
    use Auditable;

    protected $table = 'price_list_items';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['min_qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'lead_time_days' => 'integer'];
    }

    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
