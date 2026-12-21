<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to approve a document. `fingerprint` is a hash of what was asked about: if the document changes afterwards the
 * approval no longer matches and has to be asked for again.
 *
 * @property Carbon|null $decided_at
 */
#[Fillable(['approvable_type', 'approvable_id', 'status', 'requested_by', 'reasons', 'fingerprint', 'request_note', 'decided_by', 'decided_at', 'decision_note'])]
class Approval extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reasons' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'approvable_id');
    }
}
