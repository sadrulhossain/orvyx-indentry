<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A person at a buyer or a principal. One contact per party is the primary one (partial unique index). */
#[Fillable(['name', 'designation', 'phone', 'email', 'is_primary'])]
class ContactPerson extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'contact_persons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return MorphTo<Model, $this> */
    public function contactable(): MorphTo
    {
        return $this->morphTo();
    }
}
