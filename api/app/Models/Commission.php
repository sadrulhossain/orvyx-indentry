<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commission earned on one shipment line, fixed with the rule's name and rate at the moment it was accrued so later rule changes do not rewrite it.
 *
 * @property Carbon $accrued_on
 */
#[Fillable(['shipment_id', 'shipment_line_id', 'order_id', 'principal_id', 'sales_person_id', 'commission_rule_id', 'rule_name', 'currency_id', 'base_amount', 'rate_percent',
    'amount', 'sales_share_percent', 'sales_amount', 'accrued_on', 'status', 'commission_invoice_id'])]
class Commission extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['accrued_on' => 'date', 'base_amount' => 'decimal:2', 'rate_percent' => 'decimal:4', 'amount' => 'decimal:2', 'sales_share_percent' => 'decimal:2', 'sales_amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<SalesPerson, $this> */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(SalesPerson::class);
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** @return BelongsTo<CommissionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CommissionInvoice::class, 'commission_invoice_id');
    }
}
