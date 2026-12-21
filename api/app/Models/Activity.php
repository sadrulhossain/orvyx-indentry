<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A call, visit, email, meeting or task on a lead or a buyer. Open until `done_at` is set; overdue when open and past `due_at`.
 *
 * @property Carbon $due_at
 * @property Carbon|null $done_at
 */
#[Fillable(['type', 'subject', 'lead_id', 'buyer_id', 'sales_person_id', 'due_at', 'outcome', 'notes'])]
class Activity extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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

    /** open, done or overdue */
    public function state(): string
    {
        return match (true) {
            $this->done_at !== null => 'done',
            $this->due_at->isPast() => 'overdue',
            default => 'open',
        };
    }

    /** @param Builder<Activity> $query */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNull('done_at')->where('due_at', '<', now());
    }
}
