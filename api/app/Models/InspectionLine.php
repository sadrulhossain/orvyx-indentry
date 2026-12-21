<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing checked in an inspection, with the quantities looked at, accepted and rejected. */
#[Fillable(['description', 'qty_inspected', 'qty_accepted', 'qty_rejected', 'remark'])]
class InspectionLine extends Model
{
    use Auditable;

    protected $table = 'inspection_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty_inspected' => 'decimal:3', 'qty_accepted' => 'decimal:3', 'qty_rejected' => 'decimal:3'];
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
