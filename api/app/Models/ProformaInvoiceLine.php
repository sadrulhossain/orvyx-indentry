<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a proforma invoice, copied from the order. */
#[Fillable(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total'])]
class ProformaInvoiceLine extends Model
{
    use Auditable;

    protected $table = 'proforma_invoice_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    /** @return BelongsTo<ProformaInvoice, $this> */
    public function proformaInvoice(): BelongsTo
    {
        return $this->belongsTo(ProformaInvoice::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
