<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a quotation. The cost fields are internal: never printed, shown only to users who may view costs. */
#[Fillable(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total', 'lead_time_days', 'cost_price', 'cost_currency_id'])]
class QuotationLine extends Model
{
    use Auditable;

    protected $table = 'quotation_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'line_total' => 'decimal:2', 'cost_price' => 'decimal:4'];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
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

    /** @return BelongsTo<Currency, $this> */
    public function costCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'cost_currency_id');
    }
}
