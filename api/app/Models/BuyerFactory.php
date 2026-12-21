<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A plant of a buyer (deliveries and inspections go to a factory, not the head office). */
#[Fillable(['name', 'address', 'contact_name', 'contact_phone'])]
class BuyerFactory extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'buyer_factories';

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }
}
