<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Sales report
     *
     * Orders that are confirmed or beyond (not draft or cancelled) dated within `from` and `to` (default: the year so far), grouped by `by` = `month` (default), `buyer`, `sales_person` or `principal`,
     * with the number of orders and their total per currency. `?format=csv` downloads it. Needs `reports.view` and `orders.view`.
     */
    public function sales(Request $request): JsonResponse|StreamedResponse
    {
        Gate::authorize('viewAny', Order::class);
        [$from, $to, $by] = $this->range($request, ['month', 'buyer', 'sales_person', 'principal']);

        $label = match ($by) {
            'month' => "to_char(orders.order_date, 'YYYY-MM')",
            'buyer' => 'buyers.name',
            'sales_person' => "coalesce(sales_persons.name, 'Unassigned')",
            default => "coalesce(principals.name, 'None')",
        };

        $rows = DB::table('orders')->join('currencies', 'currencies.id', '=', 'orders.currency_id')->join('buyers', 'buyers.id', '=', 'orders.buyer_id')
            ->leftJoin('sales_persons', 'sales_persons.id', '=', 'orders.sales_person_id')->leftJoin('principals', 'principals.id', '=', 'orders.principal_id')
            ->whereNull('orders.deleted_at')->whereIn('orders.status', ['confirmed', 'in_progress', 'completed'])->whereBetween('orders.order_date', [$from, $to])
            ->groupByRaw("{$label}, currencies.code")->orderByRaw("{$label}, currencies.code")
            ->selectRaw("{$label} as label, currencies.code as currency, count(*) as orders, sum(orders.total) as total")->get()
            ->map(fn ($r) => ['label' => $r->label, 'currency' => $r->currency, 'orders' => (int) $r->orders, 'total' => $this->money($r->total)])->all();

        return $this->respond($request, 'sales-report.csv', ['by', 'currency', 'orders', 'total'], ['label', 'currency', 'orders', 'total'], $rows, $from, $to, $by);
    }

    /**
     * Commission statement
     *
     * Commission accrued within `from` and `to` (default: the year so far), grouped by `by` = `principal` (default) or `sales_person`, per currency: accrued, billed on a commission invoice,
     * on invoices paid in full, and the sales share accrued and earned (on fully paid invoices). Cancelled commission is left out. `?format=csv` downloads it.
     */
    public function commission(Request $request): JsonResponse|StreamedResponse
    {
        [$from, $to, $by] = $this->range($request, ['principal', 'sales_person'], 'principal');
        $label = $by === 'principal' ? 'principals.name' : "coalesce(sales_persons.name, 'Unassigned')";
        $paid = "commission_invoices.status = 'issued' and commission_invoices.paid_amount >= commission_invoices.total";

        $rows = DB::table('commissions')->join('currencies', 'currencies.id', '=', 'commissions.currency_id')->join('principals', 'principals.id', '=', 'commissions.principal_id')
            ->leftJoin('sales_persons', 'sales_persons.id', '=', 'commissions.sales_person_id')->leftJoin('commission_invoices', 'commission_invoices.id', '=', 'commissions.commission_invoice_id')
            ->where('commissions.status', 'accrued')->whereBetween('commissions.accrued_on', [$from, $to])
            ->groupByRaw("{$label}, currencies.code")->orderByRaw("{$label}, currencies.code")
            ->selectRaw("{$label} as label, currencies.code as currency, sum(commissions.amount) as accrued, "
                .'coalesce(sum(commissions.amount) filter (where commissions.commission_invoice_id is not null), 0) as invoiced, '
                ."coalesce(sum(commissions.amount) filter (where {$paid}), 0) as paid_invoices, sum(commissions.sales_amount) as sales_share, "
                ."coalesce(sum(commissions.sales_amount) filter (where {$paid}), 0) as sales_earned")->get()
            ->map(fn ($r) => ['label' => $r->label, 'currency' => $r->currency, 'accrued' => $this->money($r->accrued), 'invoiced' => $this->money($r->invoiced),
                'paid_invoices' => $this->money($r->paid_invoices), 'sales_share' => $this->money($r->sales_share), 'sales_earned' => $this->money($r->sales_earned)])->all();

        return $this->respond($request, 'commission-statement.csv', ['by', 'currency', 'accrued', 'invoiced', 'on_paid_invoices', 'sales_share', 'sales_earned'],
            ['label', 'currency', 'accrued', 'invoiced', 'paid_invoices', 'sales_share', 'sales_earned'], $rows, $from, $to, $by);
    }

    /**
     * Commission receivables
     *
     * What principals still owe on issued commission invoices today, per principal and currency, aged by days past the due date: not yet due, 1 to 30, 31 to 60 and over 60.
     * `?format=csv` downloads it.
     */
    public function receivables(Request $request): JsonResponse|StreamedResponse
    {
        $today = today()->toDateString();
        $out = '(commission_invoices.total - commission_invoices.paid_amount)';
        $late = "(date '{$today}' - commission_invoices.due_date)";

        $rows = DB::table('commission_invoices')->join('currencies', 'currencies.id', '=', 'commission_invoices.currency_id')->join('principals', 'principals.id', '=', 'commission_invoices.principal_id')
            ->whereNull('commission_invoices.deleted_at')->where('commission_invoices.status', 'issued')->whereColumn('commission_invoices.paid_amount', '<', 'commission_invoices.total')
            ->groupBy('principals.name', 'currencies.code')->orderBy('principals.name')->orderBy('currencies.code')
            ->selectRaw('principals.name as label, currencies.code as currency, '
                ."coalesce(sum({$out}) filter (where commission_invoices.due_date is null or {$late} <= 0), 0) as not_due, "
                ."coalesce(sum({$out}) filter (where {$late} between 1 and 30), 0) as d1_30, coalesce(sum({$out}) filter (where {$late} between 31 and 60), 0) as d31_60, "
                ."coalesce(sum({$out}) filter (where {$late} > 60), 0) as d61_plus, sum({$out}) as total")->get()
            ->map(fn ($r) => ['label' => $r->label, 'currency' => $r->currency, 'not_due' => $this->money($r->not_due), 'd1_30' => $this->money($r->d1_30),
                'd31_60' => $this->money($r->d31_60), 'd61_plus' => $this->money($r->d61_plus), 'total' => $this->money($r->total)])->all();

        if ($request->query('format') === 'csv') {
            return Csv::download('receivables.csv', ['principal', 'currency', 'not_due', '1_30_days', '31_60_days', 'over_60_days', 'total'], array_map(fn ($r) => array_values($r), $rows));
        }

        return response()->json(['data' => $rows, 'meta' => ['as_of' => $today]]);
    }

    /**
     * Read and validate the date range and grouping.
     *
     * @param  list<string>  $groups
     * @return array{0: string, 1: string, 2: string}
     */
    private function range(Request $request, array $groups, ?string $default = null): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date', 'after_or_equal:from'], 'by' => ['sometimes', Rule::in($groups)], 'format' => ['sometimes', Rule::in(['json', 'csv'])],
        ]);

        return [$data['from'] ?? now()->startOfYear()->toDateString(), $data['to'] ?? today()->toDateString(), $data['by'] ?? $default ?? $groups[0]];
    }

    /**
     * @param  list<string>  $csvHeaders
     * @param  list<string>  $keys
     * @param  list<array<string, mixed>>  $rows
     */
    private function respond(Request $request, string $file, array $csvHeaders, array $keys, array $rows, string $from, string $to, string $by): JsonResponse|StreamedResponse
    {
        if ($request->query('format') === 'csv') {
            return Csv::download($file, $csvHeaders, array_map(fn ($r) => array_map(fn ($k) => $r[$k], $keys), $rows));
        }

        return response()->json(['data' => $rows, 'meta' => ['from' => $from, 'to' => $to, 'by' => $by]]);
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
