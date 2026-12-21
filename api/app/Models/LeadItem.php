<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An item a lead is interested in (FI6 starts a quotation from these). */
#[Fillable(['item_id', 'qty', 'unit_id', 'note'])]
class LeadItem extends Model
{
    use Auditable;

    protected $table = 'lead_items';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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
