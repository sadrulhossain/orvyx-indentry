<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** For models listed in config/attachments.php. Deleting the record deletes its files. */
trait HasAttachments
{
    public static function bootHasAttachments(): void
    {
        static::deleted(function ($model): void {
            // A soft delete keeps the files; one by one so each file is removed and the removal audited.
            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->attachments->each->delete();
            }
        });
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
