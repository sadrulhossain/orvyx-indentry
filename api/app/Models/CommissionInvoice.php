<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * What a principal is billed for the commission accrued on shipped goods. Draft until issued; an issued one is fixed and carries the bank account it was issued with.
 *
 * @property Carbon $invoice_date
 * @property Carbon|null $due_date
 * @property Carbon|null $issued_at
 */
#[Fillable(['code', 'principal_id', 'currency_id', 'invoice_date', 'due_date', 'total', 'paid_amount', 'bank', 'notes', 'status', 'issued_at'])]
class CommissionInvoice extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'issued_at' => 'datetime', 'bank' => 'array', 'total' => 'decimal:2', 'paid_amount' => 'decimal:2'];
    }

    /** What is still owed. */
    public function outstanding(): BigDecimal
    {
        return BigDecimal::of((string) $this->total)->minus((string) $this->paid_amount);
    }

    /** unpaid, partial or paid (blank for a draft or cancelled invoice). */
    public function paymentStatus(): ?string
    {
        if ($this->status !== 'issued') {
            return null;
        }

        return $this->outstanding()->isLessThanOrEqualTo(0) ? 'paid' : (BigDecimal::of((string) $this->paid_amount)->isZero() ? 'unpaid' : 'partial');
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

    /** @return HasMany<Commission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class)->orderBy('id');
    }

    /** @return HasMany<MoneyReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(MoneyReceipt::class)->orderBy('id');
    }
}
