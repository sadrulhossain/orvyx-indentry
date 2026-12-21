<?php

namespace App\Models;

use App\Contracts\Attachable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One consignment against an order. Planned and booked shipments hold quantity; once shipped its quantities count as shipped on the order.
 *
 * @property Carbon|null $etd
 * @property Carbon|null $eta
 * @property Carbon|null $shipped_on
 * @property Carbon|null $arrived_on
 * @property Carbon|null $delivered_on
 */
#[Fillable(['code', 'order_id', 'purchase_order_id', 'mode', 'carrier', 'vessel_or_flight', 'bl_awb_number', 'container_numbers', 'tracking_ref', 'port_of_loading_id',
    'port_of_discharge_id', 'etd', 'eta', 'shipped_on', 'arrived_on', 'delivered_on', 'transhipment', 'gross_weight', 'net_weight', 'volume', 'packages_total', 'status', 'notes'])]
class Shipment extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'etd' => 'date', 'eta' => 'date', 'shipped_on' => 'date', 'arrived_on' => 'date', 'delivered_on' => 'date', 'transhipment' => 'boolean',
            'gross_weight' => 'decimal:3', 'net_weight' => 'decimal:3', 'volume' => 'decimal:3',
        ];
    }

    /** Booked or shipped and past its ETA without arriving. */
    public function isOverdue(): bool
    {
        return in_array($this->status, ['booked', 'shipped'], true) && $this->eta !== null && $this->eta->lt(today());
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<Port, $this> */
    public function portOfLoading(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_loading_id');
    }

    /** @return BelongsTo<Port, $this> */
    public function portOfDischarge(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_discharge_id');
    }

    /** @return HasMany<ShipmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ShipmentLine::class)->orderBy('id');
    }

    /** @return HasMany<ShipmentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ShipmentDocument::class)->orderBy('id');
    }
}
