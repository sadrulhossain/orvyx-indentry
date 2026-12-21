<?php

namespace App\Models;

use App\Contracts\Attachable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A factory or company that needs machinery, spares or chemicals. */
#[Fillable(['code', 'name', 'buyer_category_id', 'country_id', 'address', 'status', 'notes'])]
class Buyer extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return BelongsTo<BuyerCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BuyerCategory::class, 'buyer_category_id');
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<BuyerFactory, $this> */
    public function factories(): HasMany
    {
        return $this->hasMany(BuyerFactory::class)->orderBy('name');
    }

    /** @return MorphMany<ContactPerson, $this> */
    public function contacts(): MorphMany
    {
        return $this->morphMany(ContactPerson::class, 'contactable')->orderByDesc('is_primary')->orderBy('name');
    }

    /** @return HasMany<BuyerAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(BuyerAssignment::class)->orderByDesc('assigned_on')->orderByDesc('id');
    }

    /** @return HasOne<BuyerAssignment, $this> */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(BuyerAssignment::class)->whereNull('ended_on');
    }
}
