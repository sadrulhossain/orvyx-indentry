<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One paper a shipment needs (invoice, packing list, bill of lading...) and whether it has been received. The files themselves are the shipment's attachments.
 *
 * @property Carbon|null $issued_on
 */
#[Fillable(['kind', 'reference', 'issued_on', 'required', 'received', 'notes'])]
class ShipmentDocument extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_on' => 'date', 'required' => 'boolean', 'received' => 'boolean'];
    }
}
