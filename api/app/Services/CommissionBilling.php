<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\CommissionInvoice;
use App\Models\PaymentVoucher;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The money rules of commission billing: which commission an invoice takes, what has been paid on it, and what is owed to a sales person.
 * A sales person's share is owed once the invoice it is on is paid in full.
 */
final class CommissionBilling
{
    /**
     * Accrued commission of a principal in a currency that is on no invoice yet.
     *
     * @return Builder<Commission>
     */
    public static function billable(int $principalId, int $currencyId): Builder
    {
        return Commission::query()->where('status', 'accrued')->whereNull('commission_invoice_id')->where('principal_id', $principalId)->where('currency_id', $currencyId);
    }

    /**
     * Put commission on an invoice and set its total.
     *
     * @param  Collection<int, Commission>  $commissions
     */
    public static function fill(CommissionInvoice $invoice, Collection $commissions): void
    {
        Commission::query()->whereKey($commissions->pluck('id'))->update(['commission_invoice_id' => $invoice->id]);
        $invoice->update(['total' => (string) $commissions->reduce(fn (BigDecimal $c, Commission $m) => $c->plus((string) $m->amount), BigDecimal::zero())]);
    }

    /** Take every commission off an invoice (it was deleted or cancelled), so it can be billed again. */
    public static function release(CommissionInvoice $invoice): void
    {
        Commission::query()->where('commission_invoice_id', $invoice->id)->update(['commission_invoice_id' => null]);
    }

    /** Recompute what has been received on an invoice from its receipts that are not void. */
    public static function syncPaid(CommissionInvoice $invoice): void
    {
        $invoice->update(['paid_amount' => (string) BigDecimal::of((string) $invoice->receipts()->where('status', 'recorded')->sum('amount'))->toScale(2)]);
    }

    /** Sales share earned by a person in a currency: that on commission whose invoice is paid in full. */
    public static function earned(int $salesPersonId, int $currencyId): BigDecimal
    {
        $sum = Commission::query()->where('sales_person_id', $salesPersonId)->where('currency_id', $currencyId)->where('status', 'accrued')
            ->whereHas('invoice', fn ($q) => $q->where('status', 'issued')->whereColumn('paid_amount', '>=', 'total'))->sum('sales_amount');

        return BigDecimal::of((string) $sum);
    }

    /** What has been paid out to a sales person in a currency. */
    public static function paidOut(int $salesPersonId, int $currencyId, ?int $exceptVoucherId = null): BigDecimal
    {
        return BigDecimal::of((string) PaymentVoucher::query()->where('sales_person_id', $salesPersonId)->where('currency_id', $currencyId)->where('status', 'recorded')
            ->when($exceptVoucherId, fn ($q, $id) => $q->whereKeyNot($id))->sum('amount'));
    }

    /** What can still be paid out to a sales person in a currency (never below zero). */
    public static function payable(int $salesPersonId, int $currencyId): BigDecimal
    {
        $left = self::earned($salesPersonId, $currencyId)->minus(self::paidOut($salesPersonId, $currencyId));

        return $left->isNegative() ? BigDecimal::zero() : $left;
    }

    public static function mustBeIssued(CommissionInvoice $invoice): void
    {
        if ($invoice->status !== 'issued') {
            throw ValidationException::withMessages(['status' => 'The commission invoice is not issued.']);
        }
    }
}
