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
 * A confirmed deal with a buyer, usually made from an accepted quotation. Draft and confirmed orders can be edited; once a purchase order
 * is issued it is in progress and fixed.
 *
 * @property Carbon $order_date
 * @property Carbon|null $confirmed_at
 */
#[Fillable(['code', 'quotation_id', 'buyer_id', 'buyer_factory_id', 'principal_id', 'sales_person_id', 'order_date', 'buyer_po_ref', 'currency_id', 'payment_term_id',
    'shipping_term_id', 'port_id', 'delivery_note', 'terms', 'notes', 'discount_amount', 'tax_percent', 'subtotal', 'tax_amount', 'total', 'status', 'confirmed_at'])]
class Order extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_date' => 'date', 'confirmed_at' => 'datetime', 'discount_amount' => 'decimal:2', 'tax_percent' => 'decimal:2', 'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function isEditable(): bool
    {
        return in_array($this->status, config('orders.editable'), true);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<BuyerFactory, $this> */
    public function factory(): BelongsTo
    {
        return $this->belongsTo(BuyerFactory::class, 'buyer_factory_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<SalesPerson, $this> */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(SalesPerson::class);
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

    /** @return BelongsTo<ShippingTerm, $this> */
    public function shippingTerm(): BelongsTo
    {
        return $this->belongsTo(ShippingTerm::class);
    }

    /** @return BelongsTo<Port, $this> */
    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<ProformaInvoice, $this> */
    public function proformaInvoices(): HasMany
    {
        return $this->hasMany(ProformaInvoice::class)->orderByDesc('id');
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderByDesc('id');
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /** @return HasMany<LetterOfCredit, $this> */
    public function lettersOfCredit(): HasMany
    {
        return $this->hasMany(LetterOfCredit::class)->orderByDesc('id');
    }
}
