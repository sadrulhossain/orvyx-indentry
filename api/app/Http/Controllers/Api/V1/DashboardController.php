<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CommissionInvoice;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Licence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    /**
     * Dashboard counts
     *
     * Counts for every module the user may view; modules the user cannot view, or that are switched off, are left out. Business counts: `leads_open`, `quotations_open` (draft or sent),
     * `orders_open` (draft, confirmed or in progress), `shipments_in_transit` (booked or shipped), `shipments_overdue`, `invoices_unpaid` (issued commission invoices not paid in full).
     * With `audit.view`, `series.changes_by_day` counts audit entries for each of the last 14 days. With `orders.view`, `series.orders_by_month` counts orders (confirmed or beyond) for each
     * of the last 6 months. With `commission_invoices.view`, `series.receivable` lists what is still owed on issued commission invoices per currency.
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $counts = [];

        if ($user->can('users.view')) {
            $counts['users'] = User::query()->count();
        }

        if ($user->can('roles.view')) {
            $counts['roles'] = Role::query()->where('guard_name', 'api')->count();
        }

        $series = $user->can('audit.view') ? ['changes_by_day' => $this->changesByDay()] : [];

        if ($this->allowed($user, 'leads.view', 'crm')) {
            $counts['leads_open'] = Lead::query()->whereNotIn('stage', ['won', 'lost'])->count();
        }

        if ($this->allowed($user, 'quotations.view', 'quotations')) {
            $counts['quotations_open'] = Quotation::query()->whereIn('status', ['draft', 'sent'])->count();
        }

        if ($this->allowed($user, 'orders.view', 'orders')) {
            $counts['orders_open'] = Order::query()->whereIn('status', ['draft', 'confirmed', 'in_progress'])->count();
            $series['orders_by_month'] = $this->ordersByMonth();
        }

        if ($this->allowed($user, 'shipments.view', 'shipments')) {
            $counts['shipments_in_transit'] = Shipment::query()->whereIn('status', ['booked', 'shipped'])->count();
            $counts['shipments_overdue'] = Shipment::query()->whereIn('status', ['booked', 'shipped'])->whereDate('eta', '<', today())->count();
        }

        if ($this->allowed($user, 'commission_invoices.view', 'commission')) {
            $unpaid = CommissionInvoice::query()->where('status', 'issued')->whereColumn('paid_amount', '<', 'total');
            $counts['invoices_unpaid'] = (clone $unpaid)->count();
            $series['receivable'] = $unpaid->toBase()->join('currencies', 'currencies.id', '=', 'commission_invoices.currency_id')->groupBy('currencies.code')->orderBy('currencies.code')
                ->selectRaw('currencies.code as currency, sum(commission_invoices.total - commission_invoices.paid_amount) as amount')->get()
                ->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', '')])->all();
        }

        return response()->json(['data' => $counts, 'series' => (object) $series]);
    }

    private function allowed(User $user, string $permission, string $module): bool
    {
        return Licence::enabled($module) && $user->can($permission);
    }

    /** @return list<array{month: string, count: int}> oldest first, months without orders included */
    private function ordersByMonth(): array
    {
        $from = now()->startOfMonth()->subMonths(5);
        $totals = Order::query()->toBase()->whereNull('deleted_at')->whereIn('status', ['confirmed', 'in_progress', 'completed'])->where('order_date', '>=', $from->toDateString())
            ->select(DB::raw("to_char(order_date, 'YYYY-MM') as month"), DB::raw('count(*) as total'))->groupBy('month')->pluck('total', 'month');

        return array_map(function (int $i) use ($from, $totals): array {
            $month = $from->copy()->addMonths($i)->format('Y-m');

            return ['month' => $month, 'count' => (int) ($totals[$month] ?? 0)];
        }, range(0, 5));
    }

    /** @return list<array{date: string, count: int}> oldest first, days without entries included */
    private function changesByDay(): array
    {
        $from = now()->subDays(13)->startOfDay();
        $totals = AuditLog::query()->toBase()
            ->where('created_at', '>=', $from)
            ->selectRaw('created_at::date as day, count(*) as total')
            ->groupByRaw('1')
            ->pluck('total', 'day');

        return array_map(function (int $i) use ($from, $totals): array {
            $date = $from->copy()->addDays($i)->toDateString();

            return ['date' => $date, 'count' => (int) ($totals[$date] ?? 0)];
        }, range(0, 13));
    }
}
