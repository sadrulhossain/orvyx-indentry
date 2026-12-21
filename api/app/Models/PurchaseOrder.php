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
 * What we order from the principal to fill a buyer's order, in the principal's currency.
 *
 * @property Carbon $po_date
 * @property Carbon|null $issued_at
 * @property Carbon|null $acknowledged_at
 */
#[Fillable(['code', 'order_id', 'principal_id', 'po_date', 'currency_id', 'payment_term_id', 'shipping_term_id', 'terms', 'notes', 'total', 'status', 'issued_at', 'acknowledged_at'])]
class PurchaseOrder extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'purchase_orders';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['po_date' => 'date', 'issued_at' => 'datetime', 'acknowledged_at' => 'datetime', 'total' => 'decimal:2'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** @return BelongsTo<PaymentTerm, $this> */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<ShippingTerm, $this> */
    public function shippingTerm(): BelongsTo
    {
        return $this->belongsTo(ShippingTerm::class);
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort')->orderBy('id');
    }
}
