<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money a principal paid against a commission invoice. A receipt is never edited or deleted; a mistaken one is voided.
 *
 * @property Carbon $received_on
 */
#[Fillable(['code', 'commission_invoice_id', 'received_on', 'amount', 'method', 'reference', 'notes', 'status'])]
class MoneyReceipt extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<CommissionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CommissionInvoice::class, 'commission_invoice_id');
    }
}
