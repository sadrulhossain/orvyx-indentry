<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A spare part supplied for a shipped unit after the sale.
 *
 * @property Carbon $supplied_on
 */
#[Fillable(['serial_record_id', 'item_id', 'qty', 'supplied_on', 'notes'])]
class SpareSupply extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'supplied_on' => 'date'];
    }

    /** @return BelongsTo<SerialRecord, $this> */
    public function serial(): BelongsTo
    {
        return $this->belongsTo(SerialRecord::class, 'serial_record_id');
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
