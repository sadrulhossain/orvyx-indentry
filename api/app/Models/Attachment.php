<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['path', 'name', 'mime', 'size', 'user_id'])]
class Attachment extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::deleted(fn (Attachment $attachment) => Storage::disk('uploads')->delete($attachment->path));
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
