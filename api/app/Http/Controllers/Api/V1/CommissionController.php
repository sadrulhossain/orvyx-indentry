<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CommissionResource;
use App\Models\Commission;
use App\Models\Shipment;
use App\Services\CommissionService;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CommissionController extends Controller
{
    private const WITH = ['shipment', 'order', 'principal', 'salesPerson', 'currency'];

    /**
     * List accrued commission
     *
     * `?search=` (principal rule name), `?sort=`, `?status=accrued|cancelled`, `?principal_id=`, `?sales_person_id=`, `?shipment_id=`, `?order_id=`, `?per_page=` (max 100).
     * `meta.totals` sums the filtered, not cancelled rows per currency: commission and the sales person's share.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Commission::class);

        $query = ListQuery::apply(
            Commission::query()->with(self::WITH),
            $request,
            search: ['rule_name'],
            sortable: ['accrued_on', 'amount', 'status', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
                'shipment_id' => fn (Builder $q, string $v) => $q->where('shipment_id', (int) $v),
                'order_id' => fn (Builder $q, string $v) => $q->where('order_id', (int) $v),
            ],
            default: '-accrued_on',
        );

        $totals = (clone $query)->reorder()->where('status', 'accrued')->join('currencies', 'currencies.id', '=', 'commissions.currency_id')
            ->groupBy('currencies.code')->selectRaw('currencies.code as currency, sum(commissions.amount) as amount, sum(commissions.sales_amount) as sales_amount')->get()
            ->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', ''), 'sales_amount' => number_format((float) $r->sales_amount, 2, '.', '')]);

        return CommissionResource::collection($query->paginate(ListQuery::perPage($request)))->additional(['meta' => ['totals' => $totals]])->response();
    }

    /** Redo the open commission of a shipment that has sailed under today's rules; cancelled accruals stay as they are. Returns the number written. */
    public function recalculate(Shipment $shipment): AnonymousResourceCollection
    {
        Gate::authorize('accrue', Commission::class);

        if (! in_array($shipment->status, config('shipments.sailed'), true)) {
            throw ValidationException::withMessages(['status' => 'Commission accrues only once the shipment has left.']);
        }

        DB::transaction(fn () => CommissionService::accrue($shipment, true));

        return CommissionResource::collection(Commission::query()->with(self::WITH)->where('shipment_id', $shipment->id)->orderBy('id')->get());
    }
}
