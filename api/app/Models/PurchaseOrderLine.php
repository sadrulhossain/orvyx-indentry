<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a purchase order: what we buy from the principal, at the principal's price. */
#[Fillable(['order_line_id', 'sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'line_total', 'lead_time_days'])]
class PurchaseOrderLine extends Model
{
    use Auditable;

    protected $table = 'purchase_order_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'line_total' => 'decimal:2'];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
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
