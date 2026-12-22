<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CommissionRuleRequest;
use App\Http\Resources\Api\V1\CommissionRuleResource;
use App\Models\CommissionRule;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CommissionRuleController extends Controller
{
    /**
     * List commission rules
     *
     * `?search=` (name), `?sort=`, `?principal_id=`, `?active=1|0`, `?per_page=` (max 100). A rule with no principal or category applies to any.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CommissionRule::class);

        return CommissionRuleResource::collection(ListQuery::apply(
            CommissionRule::query()->with(['principal', 'category']),
            $request,
            search: ['name'],
            sortable: ['name', 'rate_percent', 'valid_from', 'active', 'created_at'],
            filters: [
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
                'active' => fn (Builder $q, string $v) => $q->where('active', $v === '1'),
            ],
            default: 'name',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a commission rule */
    public function show(CommissionRule $commissionRule): CommissionRuleResource
    {
        Gate::authorize('view', $commissionRule);

        return new CommissionRuleResource($commissionRule->load(['principal', 'category']));
    }

    /** Create a commission rule */
    public function store(CommissionRuleRequest $request): CommissionRuleResource
    {
        return new CommissionRuleResource(CommissionRule::query()->create($request->validated())->load(['principal', 'category']));
    }

    /** Update a commission rule (commission already accrued keeps the rate it was made under) */
    public function update(CommissionRuleRequest $request, CommissionRule $commissionRule): CommissionRuleResource
    {
        $commissionRule->update($request->validated());

        return new CommissionRuleResource($commissionRule->load(['principal', 'category']));
    }

    /** Delete a commission rule */
    public function destroy(CommissionRule $commissionRule): Response
    {
        Gate::authorize('delete', $commissionRule);
        $commissionRule->delete();

        return response()->noContent();
    }
}
