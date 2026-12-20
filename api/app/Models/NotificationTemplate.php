<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'subject', 'body', 'in_app', 'email'])]
class NotificationTemplate extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean'];
    }
}
