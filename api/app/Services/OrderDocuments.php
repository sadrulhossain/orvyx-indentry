<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProformaInvoice;
use App\Support\Settings;

/** What the documents around an order share: the bank account, the letter-of-credit rule, and keeping proforma invoices in step with the order. */
final class OrderDocuments
{
    /**
     * The bank account for a currency code: the one set for it in settings, else one with no currency, else none.
     *
     * @return array<string, mixed>|null
     */
    public static function bankFor(string $currencyCode): ?array
    {
        $banks = collect((array) Settings::get('bank_accounts'));

        return $banks->firstWhere('currency', $currencyCode) ?? $banks->first(fn ($b) => empty($b['currency']));
    }

    /**
     * Company details, header and footer for a printed document, all from settings.
     *
     * @return array<string, mixed>
     */
    public static function letterhead(): array
    {
        return [
            'company' => ['name' => Settings::get('company_name'), 'address' => Settings::get('address'), 'phone' => Settings::get('phone'), 'email' => Settings::get('email'), 'website' => Settings::get('website')],
            'header' => Settings::get('doc_header'),
            'footer' => Settings::get('doc_footer'),
        ];
    }

    /** Whether the order's payment term is a letter of credit (its code starts with config orders.lc_payment_prefix). */
    public static function requiresLc(Order $order): bool
    {
        $code = $order->paymentTerm?->code;

        return $code !== null && str_starts_with(strtoupper($code), strtoupper((string) config('orders.lc_payment_prefix')));
    }

    /** Whether the order has a letter of credit its bank has accepted (or amended and accepted). */
    public static function hasUsableLc(Order $order): bool
    {
        return $order->lettersOfCredit()->whereIn('status', config('orders.lc_usable'))->exists();
    }

    /** Copy the order's header figures and lines into a proforma invoice, replacing its lines. */
    public static function fillProforma(Order $order, ProformaInvoice $pi): void
    {
        $pi->forceFill([
            'currency_id' => $order->currency_id, 'discount_amount' => $order->discount_amount, 'tax_percent' => $order->tax_percent,
            'subtotal' => $order->subtotal, 'tax_amount' => $order->tax_amount, 'total' => $order->total,
        ])->save();
        $pi->lines()->delete();

        foreach ($order->lines()->get() as $line) {
            $pi->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total']));
        }
    }

    /**
     * The order changed: a draft proforma invoice is re-copied, an issued one is cancelled (it no longer matches what was sent).
     *
     * @return int how many issued proforma invoices were cancelled
     */
    public static function refreshProformas(Order $order): int
    {
        $order->proformaInvoices()->where('status', 'draft')->get()->each(fn (ProformaInvoice $pi) => self::fillProforma($order, $pi));

        return $order->proformaInvoices()->where('status', 'issued')->update(['status' => 'cancelled']);
    }
}
