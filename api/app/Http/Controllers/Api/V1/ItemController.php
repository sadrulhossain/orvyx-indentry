<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ItemRequest;
use App\Http\Requests\Api\V1\ItemSpecsRequest;
use App\Http\Resources\Api\V1\ItemResource;
use App\Http\Resources\Api\V1\PriceListLineResource;
use App\Models\Item;
use App\Models\PriceListItem;
use App\Support\Csv;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItemController extends Controller
{
    private const WITH = ['template', 'category', 'principal', 'unit', 'hazardClass'];

    /**
     * List items
     *
     * `?search=` (code, name, HS code), `?sort=`, `?item_template_id=`, `?item_category_id=`, `?principal_id=`,
     * `?active=1|0`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Item::class);

        return ItemResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show an item */
    public function show(Item $item): ItemResource
    {
        Gate::authorize('view', $item);

        return new ItemResource($item->load(self::WITH));
    }

    /** Create an item */
    public function store(ItemRequest $request): ItemResource
    {
        return new ItemResource(Item::query()->create($request->validated())->load(self::WITH));
    }

    /** Update an item (changing its template clears the spec values, which belong to the old template) */
    public function update(ItemRequest $request, Item $item): ItemResource
    {
        $item->fill($request->validated());

        if ($item->isDirty('item_template_id')) {
            $item->specs = null;
        }

        $item->save();

        return new ItemResource($item->load(self::WITH));
    }

    /** Set the values of the item's template fields */
    public function specs(ItemSpecsRequest $request, Item $item): ItemResource
    {
        $item->update(['specs' => $request->specs()]);

        return new ItemResource($item->load(self::WITH));
    }

    /** Delete an item (soft delete; price lines keep pointing at it) */
    public function destroy(Item $item): Response
    {
        Gate::authorize('delete', $item);
        $item->delete();

        return response()->noContent();
    }

    /** Current prices of an item: its lines in active price lists whose dates cover today */
    public function prices(Item $item): AnonymousResourceCollection
    {
        Gate::authorize('view', $item);

        $lines = PriceListItem::query()
            ->where('item_id', $item->id)
            ->whereHas('priceList', fn (Builder $q) => $q->where('status', 'active')->whereDate('valid_from', '<=', today())
                ->where(fn (Builder $d) => $d->whereNull('valid_to')->orWhereDate('valid_to', '>=', today())))
            ->with(['unit', 'priceList.currency', 'priceList.principal'])
            ->orderBy('min_qty')->orderBy('unit_price')
            ->get();

        return PriceListLineResource::collection($lines);
    }

    /** Export items as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Item::class);

        return Csv::download('items.csv', ['code', 'name', 'template', 'category', 'principal', 'unit', 'hazard_class', 'hs_code', 'active'], $this->query($request)->lazy()->map(
            fn (Item $i) => [$i->code, $i->name, $i->template?->name, $i->category?->name, $i->principal?->name, $i->unit?->code, $i->hazardClass?->name, $i->hs_code, $i->active ? 'yes' : 'no'],
        ));
    }

    /** @return Builder<Item> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Item::query()->with(self::WITH),
            $request,
            search: ['code', 'name', 'hs_code'],
            sortable: ['code', 'name', 'created_at'],
            filters: [
                'item_template_id' => fn (Builder $q, string $v) => $q->where('item_template_id', (int) $v),
                'item_category_id' => fn (Builder $q, string $v) => $q->where('item_category_id', (int) $v),
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
                'active' => fn (Builder $q, string $v) => $q->where('active', $v === '1'),
            ],
            default: 'name',
        );
    }
}
