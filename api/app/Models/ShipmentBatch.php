<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A batch (lot) that is part of a shipment line, for goods such as chemicals that are traced by batch and expiry date.
 *
 * @property Carbon|null $mfg_date
 * @property Carbon|null $expiry_date
 */
#[Fillable(['shipment_line_id', 'batch_no', 'qty', 'mfg_date', 'expiry_date', 'notes'])]
class ShipmentBatch extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'mfg_date' => 'date', 'expiry_date' => 'date'];
    }

    /** @return BelongsTo<ShipmentLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(ShipmentLine::class, 'shipment_line_id');
    }
}
