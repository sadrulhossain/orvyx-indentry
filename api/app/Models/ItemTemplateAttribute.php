<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One spec field of an item template. */
#[Fillable(['key', 'label', 'type', 'unit_id', 'options', 'required', 'sort'])]
class ItemTemplateAttribute extends Model
{
    use Auditable;

    protected $table = 'item_template_attributes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<ItemTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ItemTemplate::class, 'item_template_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
