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
 * The buyer's letter of credit for an order. Amendments are kept as a history and applied to the figures and dates above.
 *
 * @property Carbon $issue_date
 * @property Carbon $expiry_date
 * @property Carbon|null $latest_shipment_date
 */
#[Fillable(['order_id', 'lc_number', 'issuing_bank', 'advising_bank', 'amount', 'currency_id', 'issue_date', 'expiry_date', 'latest_shipment_date',
    'tolerance_percent', 'partial_shipment_allowed', 'transshipment_allowed', 'status', 'notes'])]
class LetterOfCredit extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    protected $table = 'letters_of_credit';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date', 'expiry_date' => 'date', 'latest_shipment_date' => 'date', 'amount' => 'decimal:2', 'tolerance_percent' => 'decimal:2',
            'partial_shipment_allowed' => 'boolean', 'transshipment_allowed' => 'boolean',
        ];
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

    /** @return HasMany<LcAmendment, $this> */
    public function amendments(): HasMany
    {
        return $this->hasMany(LcAmendment::class)->orderBy('amendment_no');
    }
}
