<?php

namespace App\Services;

use App\Models\CommissionInvoice;
use App\Models\PaymentVoucher;
use Brick\Math\BigDecimal;

/**
 * Running ledgers worked out from the documents (nothing is stored). A principal's ledger is what we billed them (debit) less what they paid (credit);
 * a sales person's ledger is the share earned on fully paid invoices (credit) less what was paid out (debit). The balance is kept per currency.
 */
final class LedgerService
{
    /**
     * @return array{entries: list<array<string, mixed>>, balances: list<array{currency: string, balance: string}>}
     */
    public static function principal(int $principalId, ?int $currencyId): array
    {
        $rows = [];
        $invoices = CommissionInvoice::query()->with(['currency', 'receipts' => fn ($q) => $q->where('status', 'recorded')])
            ->where('principal_id', $principalId)->where('status', 'issued')->when($currencyId, fn ($q, $id) => $q->where('currency_id', $id))->get();

        foreach ($invoices as $invoice) {
            $rows[] = ['date' => $invoice->invoice_date->toDateString(), 'order' => 0, 'ref' => $invoice->code, 'kind' => 'invoice', 'currency' => $invoice->currency->code,
                'debit' => (string) $invoice->total, 'credit' => '0.00', 'id' => $invoice->id];

            foreach ($invoice->receipts as $receipt) {
                $rows[] = ['date' => $receipt->received_on->toDateString(), 'order' => 1, 'ref' => $receipt->code, 'kind' => 'receipt', 'currency' => $invoice->currency->code,
                    'debit' => '0.00', 'credit' => (string) $receipt->amount, 'id' => $receipt->id];
            }
        }

        return self::run($rows, credit: false);
    }

    /**
     * @return array{entries: list<array<string, mixed>>, balances: list<array{currency: string, balance: string}>}
     */
    public static function salesPerson(int $salesPersonId, ?int $currencyId): array
    {
        $rows = [];
        $invoices = CommissionInvoice::query()->with(['currency', 'commissions' => fn ($q) => $q->where('sales_person_id', $salesPersonId)->where('status', 'accrued'),
            'receipts' => fn ($q) => $q->where('status', 'recorded')])
            ->where('status', 'issued')->whereColumn('paid_amount', '>=', 'total')->when($currencyId, fn ($q, $id) => $q->where('currency_id', $id))
            ->whereHas('commissions', fn ($q) => $q->where('sales_person_id', $salesPersonId)->where('status', 'accrued'))->get();

        foreach ($invoices as $invoice) {
            $share = $invoice->commissions->reduce(fn (BigDecimal $c, $m) => $c->plus((string) $m->sales_amount), BigDecimal::zero());
            $rows[] = ['date' => $invoice->receipts->max('received_on')?->toDateString() ?? $invoice->invoice_date->toDateString(), 'order' => 0, 'ref' => $invoice->code, 'kind' => 'share',
                'currency' => $invoice->currency->code, 'debit' => '0.00', 'credit' => (string) $share->toScale(2), 'id' => $invoice->id];
        }

        foreach (PaymentVoucher::query()->with('currency')->where('sales_person_id', $salesPersonId)->where('status', 'recorded')->when($currencyId, fn ($q, $id) => $q->where('currency_id', $id))->get() as $v) {
            $rows[] = ['date' => $v->paid_on->toDateString(), 'order' => 1, 'ref' => $v->code, 'kind' => 'payout', 'currency' => $v->currency->code, 'debit' => (string) $v->amount, 'credit' => '0.00', 'id' => $v->id];
        }

        return self::run($rows, credit: true);
    }

    /**
     * Order the rows and add the running balance per currency. `$credit` says which side adds to the balance.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{entries: list<array<string, mixed>>, balances: list<array{currency: string, balance: string}>}
     */
    private static function run(array $rows, bool $credit): array
    {
        usort($rows, fn ($a, $b) => [$a['date'], $a['order'], $a['id']] <=> [$b['date'], $b['order'], $b['id']]);
        $balance = [];

        foreach ($rows as &$row) {
            $change = BigDecimal::of($row['debit'])->minus($row['credit']);
            $row['_n'] = $credit ? $change->negated() : $change;
            $balance[$row['currency']] = ($balance[$row['currency']] ?? BigDecimal::zero())->plus($row['_n']);
            $row['balance'] = $balance[$row['currency']]->toScale(2)->toString();
            unset($row['_n'], $row['order']);
        }

        unset($row);
        ksort($balance);

        return ['entries' => $rows, 'balances' => collect($balance)->map(fn ($b, $c) => ['currency' => (string) $c, 'balance' => $b->toScale(2)->toString()])->values()->all()];
    }
}
