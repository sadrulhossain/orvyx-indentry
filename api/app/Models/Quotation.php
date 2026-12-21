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
 * An offer to a buyer. The code is shared by its revisions; only the newest revision is current. A draft is edited freely,
 * a sent quotation is fixed (revise it to change it).
 *
 * @property Carbon $quote_date
 * @property Carbon $valid_until
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at
 */
#[Fillable(['buyer_id', 'buyer_factory_id', 'principal_id', 'lead_id', 'sales_person_id', 'quote_date', 'valid_until', 'currency_id', 'payment_term_id',
    'shipping_term_id', 'port_id', 'delivery_note', 'terms', 'notes', 'discount_amount', 'tax_percent', 'code', 'revision', 'is_current', 'parent_id',
    'subtotal', 'tax_amount', 'total', 'status', 'sent_at', 'decided_at'])]
class Quotation extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quote_date' => 'date', 'valid_until' => 'date', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'is_current' => 'boolean',
            'discount_amount' => 'decimal:2', 'tax_percent' => 'decimal:2', 'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2',
        ];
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

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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

    /** @return BelongsTo<Quotation, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** "QT-0001" for the first revision, "QT-0001 rev 2" after that. */
    public function label(): string
    {
        return $this->revision > 1 ? "{$this->code} rev {$this->revision}" : $this->code;
    }
}
