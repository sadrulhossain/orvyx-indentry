<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ItemTemplateRequest;
use App\Http\Resources\Api\V1\ItemTemplateResource;
use App\Models\ItemTemplate;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ItemTemplateController extends Controller
{
    private const WITH = ['category', 'defaultUnit'];

    /**
     * List item templates
     *
     * `?search=` (code, name), `?sort=`, `?item_category_id=`, `?active=1|0`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ItemTemplate::class);

        $query = ListQuery::apply(
            ItemTemplate::query()->with(self::WITH)->withCount(['attributeFields', 'items']),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name', 'created_at'],
            filters: [
                'item_category_id' => fn (Builder $q, string $v) => $q->where('item_category_id', (int) $v),
                'active' => fn (Builder $q, string $v) => $q->where('active', $v === '1'),
            ],
            default: 'name',
        );

        return ItemTemplateResource::collection($query->paginate(ListQuery::perPage($request)));
    }

    /** Show an item template with its spec fields */
    public function show(ItemTemplate $itemTemplate): ItemTemplateResource
    {
        Gate::authorize('view', $itemTemplate);

        return new ItemTemplateResource($itemTemplate->load([...self::WITH, 'attributeFields.unit']));
    }

    /** Create an item template */
    public function store(ItemTemplateRequest $request): ItemTemplateResource
    {
        return new ItemTemplateResource(ItemTemplate::query()->create($request->validated())->load(self::WITH));
    }

    /** Update an item template */
    public function update(ItemTemplateRequest $request, ItemTemplate $itemTemplate): ItemTemplateResource
    {
        $itemTemplate->update($request->validated());

        return new ItemTemplateResource($itemTemplate->load(self::WITH));
    }

    /** Delete an item template (soft delete; refused while items use it) */
    public function destroy(ItemTemplate $itemTemplate): Response
    {
        Gate::authorize('delete', $itemTemplate);

        if ($itemTemplate->items()->exists()) {
            throw ValidationException::withMessages(['template' => 'Items still use this template.']);
        }

        $itemTemplate->delete();

        return response()->noContent();
    }
}
