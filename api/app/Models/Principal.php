<?php

namespace App\Models;

use App\Contracts\Attachable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The overseas manufacturer or supplier that ships the goods and pays the commission.
 *
 * @property Carbon|null $bb_permission_expires_on
 */
#[Fillable(['code', 'name', 'country_id', 'address', 'rating', 'status', 'pi_required', 'default_pi_format', 'bb_permission_number', 'bb_permission_expires_on', 'notes'])]
class Principal extends Model implements Attachable
{
    use Auditable, HasAttachments, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pi_required' => 'boolean', 'rating' => 'integer', 'bb_permission_expires_on' => 'date'];
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return MorphMany<ContactPerson, $this> */
    public function contacts(): MorphMany
    {
        return $this->morphMany(ContactPerson::class, 'contactable')->orderByDesc('is_primary')->orderBy('name');
    }
}
