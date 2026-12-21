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
 * A check of the goods (pre-shipment, factory acceptance, incoming, on site) for a buyer, usually against a quotation.
 * Planned until it is completed with a result or cancelled.
 *
 * @property Carbon $scheduled_on
 * @property Carbon|null $completed_on
 */
#[Fillable(['code', 'type', 'quotation_id', 'buyer_id', 'principal_id', 'buyer_factory_id', 'inspector_name', 'scheduled_on', 'location', 'status', 'result', 'completed_on', 'findings', 'notes'])]
class Inspection extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'completed_on' => 'date'];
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

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<BuyerFactory, $this> */
    public function factory(): BelongsTo
    {
        return $this->belongsTo(BuyerFactory::class, 'buyer_factory_id');
    }

    /** @return HasMany<InspectionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InspectionLine::class)->orderBy('id');
    }
}
