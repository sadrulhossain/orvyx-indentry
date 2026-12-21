<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The spec sheet for a kind of product ("Centrifugal pump"): which fields its items fill in. */
#[Fillable(['code', 'name', 'item_category_id', 'default_unit_id', 'default_hazard_class_id', 'description', 'active'])]
class ItemTemplate extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsTo<ItemCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    /** @return BelongsTo<HazardClass, $this> */
    public function defaultHazardClass(): BelongsTo
    {
        return $this->belongsTo(HazardClass::class, 'default_hazard_class_id');
    }

    /** @return HasMany<ItemTemplateAttribute, $this> */
    public function attributeFields(): HasMany
    {
        return $this->hasMany(ItemTemplateAttribute::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
