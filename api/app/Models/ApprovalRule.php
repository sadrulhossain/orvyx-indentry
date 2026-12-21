<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** What needs a second look: a document of `document_type` is held for approval when its `trigger` passes the `threshold`. */
#[Fillable(['name', 'document_type', 'trigger', 'threshold', 'active'])]
class ApprovalRule extends Model
{
    use Auditable, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['threshold' => 'decimal:2', 'active' => 'boolean'];
    }
}
