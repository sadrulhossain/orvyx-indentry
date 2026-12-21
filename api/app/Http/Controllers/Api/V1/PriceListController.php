<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PriceListRequest;
use App\Http\Resources\Api\V1\PriceListResource;
use App\Models\PriceList;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PriceListController extends Controller
{
    private const WITH = ['principal', 'currency'];

    /**
     * List price lists
     *
     * `?search=` (code, name), `?sort=`, `?type=`, `?status=`, `?principal_id=`, `?current=1` (active and covering today), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PriceList::class);

        $query = ListQuery::apply(
            PriceList::query()->with(self::WITH)->withCount('lines'),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name', 'valid_from', 'valid_to', 'status', 'created_at'],
            filters: [
                'type' => fn (Builder $q, string $v) => $q->where('type', $v),
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
                'current' => fn (Builder $q, string $v) => $v === '1' ? $q->where('status', 'active')->whereDate('valid_from', '<=', today())
                    ->where(fn (Builder $d) => $d->whereNull('valid_to')->orWhereDate('valid_to', '>=', today())) : $q,
            ],
            default: '-valid_from',
        );

        return PriceListResource::collection($query->paginate(ListQuery::perPage($request)));
    }

    /** Show a price list */
    public function show(PriceList $priceList): PriceListResource
    {
        Gate::authorize('view', $priceList);

        return new PriceListResource($priceList->load(self::WITH)->loadCount('lines'));
    }

    /** Create a price list (always starts as a draft) */
    public function store(PriceListRequest $request): PriceListResource
    {
        $list = PriceList::query()->create($request->validated() + ['status' => 'draft']);

        return new PriceListResource($list->load(self::WITH));
    }

    /** Update a draft price list */
    public function update(PriceListRequest $request, PriceList $priceList): PriceListResource
    {
        $priceList->update($request->validated());

        return new PriceListResource($priceList->load(self::WITH)->loadCount('lines'));
    }

    /** Delete a draft price list (an active or archived one is kept for the record: archive it instead) */
    public function destroy(PriceList $priceList): Response
    {
        Gate::authorize('delete', $priceList);

        if ($priceList->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft price list can be deleted. Archive it instead.']);
        }

        $priceList->delete();

        return response()->noContent();
    }

    /** Activate a draft: it needs lines, and no other active list of the same type, principal and currency may overlap its dates */
    public function activate(PriceList $priceList): PriceListResource
    {
        Gate::authorize('update', $priceList);

        if ($priceList->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft price list can be activated.']);
        }

        if (! $priceList->lines()->exists()) {
            throw ValidationException::withMessages(['status' => 'Add at least one price line first.']);
        }

        $clash = PriceList::query()
            ->where('status', 'active')->where('type', $priceList->type)->where('currency_id', $priceList->currency_id)
            ->when($priceList->principal_id, fn (Builder $q, int $id) => $q->where('principal_id', $id), fn (Builder $q) => $q->whereNull('principal_id'))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $priceList->valid_from))
            ->when($priceList->valid_to, fn (Builder $q, $to) => $q->whereDate('valid_from', '<=', $to))
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['status' => "Its dates overlap the active price list {$clash->code}. Archive that one or change the dates."]);
        }

        $priceList->update(['status' => 'active']);

        return new PriceListResource($priceList->load(self::WITH)->loadCount('lines'));
    }

    /** Archive an active price list (it stays readable, its prices are no longer offered) */
    public function archive(PriceList $priceList): PriceListResource
    {
        Gate::authorize('update', $priceList);

        if ($priceList->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Only an active price list can be archived.']);
        }

        $priceList->update(['status' => 'archived']);

        return new PriceListResource($priceList->load(self::WITH)->loadCount('lines'));
    }

    /** Duplicate a price list with all its lines as a new draft (a new version); the code gets "-2", "-3"... */
    public function duplicate(PriceList $priceList): JsonResponse
    {
        Gate::authorize('create', PriceList::class);

        $copy = DB::transaction(function () use ($priceList): PriceList {
            $base = preg_replace('/-\d+$/', '', $priceList->code);
            $n = 2;

            while (PriceList::query()->where('code', $base.'-'.$n)->exists()) {
                $n++;
            }

            $copy = $priceList->replicate(['status'])->fill(['code' => $base.'-'.$n, 'status' => 'draft', 'valid_from' => today()->toDateString(), 'valid_to' => null]);
            $copy->save();

            foreach ($priceList->lines as $line) {
                $copy->lines()->create($line->only(['item_id', 'unit_id', 'min_qty', 'unit_price', 'lead_time_days', 'notes']));
            }

            return $copy;
        });

        return (new PriceListResource($copy->load(self::WITH)->loadCount('lines')))->response()->setStatusCode(201);
    }
}
