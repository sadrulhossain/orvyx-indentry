<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A dated set of prices in one currency: purchase prices of one principal, or sales prices.
 *
 * @property Carbon $valid_from
 * @property Carbon|null $valid_to
 */
#[Fillable(['code', 'name', 'type', 'principal_id', 'currency_id', 'valid_from', 'valid_to', 'status', 'notes'])]
class PriceList extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_to' => 'date'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** @return HasMany<PriceListItem, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PriceListItem::class)->orderBy('item_id')->orderBy('min_qty');
    }

    /** True while the list is active and today falls in its dates. */
    public function isCurrent(): bool
    {
        return $this->status === 'active' && $this->valid_from->lte(today()) && ($this->valid_to === null || $this->valid_to->gte(today()));
    }
}
