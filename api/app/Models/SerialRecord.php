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
 * One unit that was shipped: its serial number, installation and warranty. The warranty starts on the installation date, or on the
 * shipment's delivery date until the unit is installed, and runs for `warranty_months` (the item's warranty period when none is given).
 *
 * @property Carbon|null $installed_on
 * @property int|null $warranty_months
 */
#[Fillable(['shipment_line_id', 'serial_number', 'installation_status', 'installed_on', 'installed_by', 'site', 'warranty_months', 'notes'])]
class SerialRecord extends Model
{
    use Auditable, SoftDeletes;

    public const STATUSES = ['pending', 'installed', 'commissioned'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['installed_on' => 'date', 'warranty_months' => 'integer'];
    }

    /** @return BelongsTo<ShipmentLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(ShipmentLine::class, 'shipment_line_id');
    }

    /** @return HasMany<SpareSupply, $this> */
    public function spares(): HasMany
    {
        return $this->hasMany(SpareSupply::class);
    }

    public function warrantyStart(): ?Carbon
    {
        return $this->installed_on ?? $this->line->shipment->delivered_on;
    }

    public function warrantyEnd(): ?Carbon
    {
        $start = $this->warrantyStart();

        return $start === null || $this->warranty_months === null ? null : $start->copy()->addMonthsNoOverflow($this->warranty_months);
    }

    /** none (no warranty given), not_started (not delivered or installed yet), active or expired. */
    public function warrantyStatus(): string
    {
        $end = $this->warrantyEnd();

        return match (true) {
            $this->warranty_months === null => 'none',
            $end === null => 'not_started',
            $end->lt(today()) => 'expired',
            default => 'active',
        };
    }
}
