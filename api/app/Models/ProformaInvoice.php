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
 * What the buyer pays against, made from a confirmed order. Draft until issued; an issued one is fixed and carries the bank account it was issued with.
 *
 * @property Carbon $pi_date
 * @property Carbon $valid_until
 * @property Carbon|null $issued_at
 */
#[Fillable(['code', 'order_id', 'pi_date', 'valid_until', 'currency_id', 'payment_term_id', 'bank', 'terms', 'discount_amount', 'tax_percent', 'subtotal', 'tax_amount', 'total', 'status', 'issued_at'])]
class ProformaInvoice extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'proforma_invoices';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pi_date' => 'date', 'valid_until' => 'date', 'issued_at' => 'datetime', 'bank' => 'array', 'discount_amount' => 'decimal:2', 'tax_percent' => 'decimal:2', 'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2'];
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

    /** @return HasMany<ProformaInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ProformaInvoiceLine::class)->orderBy('sort')->orderBy('id');
    }
}
