<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApprovalRuleRequest;
use App\Http\Resources\Api\V1\ApprovalRuleResource;
use App\Models\ApprovalRule;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ApprovalRuleController extends Controller
{
    /**
     * List approval rules
     *
     * `?search=` (name), `?sort=`, `?trigger=`, `?active=1|0`, `?per_page=` (max 100). The trigger and unit options are in `config/approvals.php`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ApprovalRule::class);

        return ApprovalRuleResource::collection(ListQuery::apply(
            ApprovalRule::query(),
            $request,
            search: ['name'],
            sortable: ['name', 'trigger', 'threshold', 'active', 'created_at'],
            filters: [
                'trigger' => fn (Builder $q, string $v) => $q->where('trigger', $v),
                'active' => fn (Builder $q, string $v) => $q->where('active', $v === '1'),
            ],
            default: 'name',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show an approval rule */
    public function show(ApprovalRule $approvalRule): ApprovalRuleResource
    {
        Gate::authorize('view', $approvalRule);

        return new ApprovalRuleResource($approvalRule);
    }

    /** Create an approval rule */
    public function store(ApprovalRuleRequest $request): ApprovalRuleResource
    {
        return new ApprovalRuleResource(ApprovalRule::query()->create($request->validated()));
    }

    /** Update an approval rule */
    public function update(ApprovalRuleRequest $request, ApprovalRule $approvalRule): ApprovalRuleResource
    {
        $approvalRule->update($request->validated());

        return new ApprovalRuleResource($approvalRule);
    }

    /** Delete an approval rule (requests already made keep the rule names they were made under) */
    public function destroy(ApprovalRule $approvalRule): Response
    {
        Gate::authorize('delete', $approvalRule);
        $approvalRule->delete();

        return response()->noContent();
    }
}
