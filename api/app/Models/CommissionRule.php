<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * What a principal pays on shipped goods: a percentage of the line value, optionally for one item category, within a date range.
 * `sales_share_percent` is the part of the commission passed to the sales person. The most specific rule that applies wins.
 *
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 */
#[Fillable(['name', 'principal_id', 'item_category_id', 'rate_percent', 'sales_share_percent', 'valid_from', 'valid_to', 'active', 'notes'])]
class CommissionRule extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate_percent' => 'decimal:4', 'sales_share_percent' => 'decimal:2', 'valid_from' => 'date', 'valid_to' => 'date', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<ItemCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }
}
