<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An employee or agent who brings buyers and receives a share of the commission. May be linked to a user account. */
#[Fillable(['user_id', 'code', 'name', 'phone', 'email', 'active'])]
class SalesPerson extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'sales_persons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BuyerAssignment, $this> */
    public function openAssignments(): HasMany
    {
        return $this->hasMany(BuyerAssignment::class)->whereNull('ended_on');
    }

    /** @return HasMany<BuyerAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(BuyerAssignment::class);
    }
}
