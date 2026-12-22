<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SpareSupplyRequest;
use App\Http\Resources\Api\V1\SpareSupplyResource;
use App\Models\SpareSupply;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SpareSupplyController extends Controller
{
    private const WITH = ['serial', 'item'];

    /**
     * List spares supplied
     *
     * `?sort=`, `?serial_record_id=`, `?item_id=`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SpareSupply::class);

        return SpareSupplyResource::collection(ListQuery::apply(
            SpareSupply::query()->with(self::WITH),
            $request,
            search: [],
            sortable: ['supplied_on', 'qty', 'created_at'],
            filters: [
                'serial_record_id' => fn (Builder $q, string $v) => $q->where('serial_record_id', (int) $v),
                'item_id' => fn (Builder $q, string $v) => $q->where('item_id', (int) $v),
            ],
            default: '-supplied_on',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a spare supply */
    public function show(SpareSupply $spareSupply): SpareSupplyResource
    {
        Gate::authorize('view', $spareSupply);

        return new SpareSupplyResource($spareSupply->load(self::WITH));
    }

    /** Record a spare part supplied for a shipped unit */
    public function store(SpareSupplyRequest $request): SpareSupplyResource
    {
        return new SpareSupplyResource(SpareSupply::query()->create($request->validated())->load(self::WITH));
    }

    /** Update a spare supply */
    public function update(SpareSupplyRequest $request, SpareSupply $spareSupply): SpareSupplyResource
    {
        $spareSupply->update($request->validated());

        return new SpareSupplyResource($spareSupply->load(self::WITH));
    }

    /** Delete a spare supply */
    public function destroy(SpareSupply $spareSupply): Response
    {
        Gate::authorize('delete', $spareSupply);
        $spareSupply->delete();

        return response()->noContent();
    }
}
