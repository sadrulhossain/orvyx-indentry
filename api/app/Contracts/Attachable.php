<?php

namespace App\Contracts;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A model that holds files: implement this and use the HasAttachments trait. */
interface Attachable
{
    /** @return MorphMany<Attachment, covariant Model> */
    public function attachments(): MorphMany;
}
