<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property Carbon|null $expires_on
 */
#[Fillable(['path', 'name', 'type', 'expires_on', 'mime', 'size', 'user_id'])]
class Attachment extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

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
