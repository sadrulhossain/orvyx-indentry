<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Which sales person looks after a buyer, and since when. A transfer closes the open row (ended_on) and opens a
 * new one; rows are never deleted, so the history is complete. At most one row per buyer is open (partial index).
 *
 * @property Carbon $assigned_on
 * @property Carbon|null $ended_on
 */
#[Fillable(['buyer_id', 'sales_person_id', 'assigned_on', 'ended_on', 'reason', 'assigned_by'])]
class BuyerAssignment extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['assigned_on' => 'date', 'ended_on' => 'date'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<SalesPerson, $this> */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(SalesPerson::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
