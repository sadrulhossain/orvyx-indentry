<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One amendment of a letter of credit: what changed, and the new figures it set.
 *
 * @property Carbon $amended_on
 * @property Carbon|null $new_expiry_date
 * @property Carbon|null $new_latest_shipment_date
 */
#[Fillable(['letter_of_credit_id', 'amendment_no', 'amended_on', 'description', 'new_amount', 'new_expiry_date', 'new_latest_shipment_date'])]
class LcAmendment extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amended_on' => 'date', 'new_expiry_date' => 'date', 'new_latest_shipment_date' => 'date', 'new_amount' => 'decimal:2'];
    }
}
