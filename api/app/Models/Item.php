<?php

namespace App\Models;

use App\Contracts\Attachable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A machine, spare part or chemical we can quote. `specs` holds the values of its template's spec fields. */
#[Fillable(['code', 'name', 'item_template_id', 'item_category_id', 'principal_id', 'unit_id', 'hazard_class_id', 'packing_type_id', 'warranty_period_id', 'hs_code', 'description', 'specs', 'active'])]
class Item extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'specs' => 'array'];
    }

    /** @return BelongsTo<ItemTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ItemTemplate::class, 'item_template_id');
    }

    /** @return BelongsTo<ItemCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<HazardClass, $this> */
    public function hazardClass(): BelongsTo
    {
        return $this->belongsTo(HazardClass::class);
    }

    /** @return BelongsTo<PackingType, $this> */
    public function packingType(): BelongsTo
    {
        return $this->belongsTo(PackingType::class);
    }

    /** @return BelongsTo<WarrantyPeriod, $this> */
    public function warrantyPeriod(): BelongsTo
    {
        return $this->belongsTo(WarrantyPeriod::class);
    }

    /** @return HasMany<PriceListItem, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }
}
