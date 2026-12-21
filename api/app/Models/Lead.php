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
 * A sales enquiry that moves through the pipeline. It may start from a prospect not yet in the buyer list (company and contact
 * fields) and is linked to a buyer when one exists or when it is converted.
 *
 * @property Carbon|null $expected_close_on
 * @property Carbon|null $converted_at
 */
#[Fillable(['code', 'title', 'buyer_id', 'company_name', 'contact_name', 'phone', 'email', 'source', 'sales_person_id', 'expected_value', 'currency_id', 'expected_close_on', 'notes', 'stage', 'lost_reason'])]
class Lead extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expected_close_on' => 'date', 'converted_at' => 'datetime', 'expected_value' => 'decimal:2'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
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

    /** @return HasMany<LeadItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LeadItem::class)->orderBy('id');
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderBy('due_at');
    }

    public function isClosed(): bool
    {
        return in_array($this->stage, ['won', 'lost'], true);
    }
}
