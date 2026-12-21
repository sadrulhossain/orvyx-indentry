<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SalesPersonRequest;
use App\Http\Resources\Api\V1\BuyerResource;
use App\Http\Resources\Api\V1\SalesPersonResource;
use App\Models\Buyer;
use App\Models\SalesPerson;
use App\Support\Csv;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesPersonController extends Controller
{
    /** List sales persons (`?search=` code, name, email; `?active=1|0`; `?sort=`; `?per_page=`; `?all=1` for pick lists) */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SalesPerson::class);
        $query = $this->query($request);

        return SalesPersonResource::collection($request->boolean('all') ? $query->limit(1000)->get() : $query->paginate(ListQuery::perPage($request)));
    }

    /** Show a sales person */
    public function show(SalesPerson $salesPerson): SalesPersonResource
    {
        Gate::authorize('view', $salesPerson);

        return new SalesPersonResource($salesPerson->load('user')->loadCount('openAssignments'));
    }

    /** Create a sales person */
    public function store(SalesPersonRequest $request): SalesPersonResource
    {
        return new SalesPersonResource(SalesPerson::query()->create($request->validated())->load('user'));
    }

    /** Update a sales person */
    public function update(SalesPersonRequest $request, SalesPerson $salesPerson): SalesPersonResource
    {
        $salesPerson->update($request->validated());

        return new SalesPersonResource($salesPerson->load('user')->loadCount('openAssignments'));
    }

    /** Delete a sales person (refused while buyers are still assigned; past assignments stay as history) */
    public function destroy(SalesPerson $salesPerson): Response
    {
        Gate::authorize('delete', $salesPerson);
        abort_if($salesPerson->openAssignments()->exists(), 422, 'This sales person still has buyers. Transfer them first.');
        $salesPerson->delete();

        return response()->noContent();
    }

    /** The buyers a sales person looks after now */
    public function buyers(Request $request, SalesPerson $salesPerson): AnonymousResourceCollection
    {
        Gate::authorize('view', $salesPerson);
        Gate::authorize('viewAny', Buyer::class);

        $buyers = Buyer::query()->whereHas('currentAssignment', fn (Builder $a) => $a->where('sales_person_id', $salesPerson->id))
            ->with(['category', 'country', 'currentAssignment.salesPerson', 'contacts'])->orderBy('name');

        return BuyerResource::collection($buyers->paginate(ListQuery::perPage($request)));
    }

    /** Export sales persons as CSV */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', SalesPerson::class);

        return Csv::download('sales_persons.csv', ['code', 'name', 'user_email', 'phone', 'email', 'active', 'buyers'], $this->query($request)->lazy()->map(fn (SalesPerson $s) => [
            $s->code, $s->name, $s->user?->email, $s->phone, $s->email, $s->active ? 'yes' : 'no', $s->open_assignments_count,
        ]));
    }

    /** @return Builder<SalesPerson> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            SalesPerson::query()->with('user')->withCount('openAssignments'),
            $request,
            search: ['code', 'name', 'email'],
            sortable: ['code', 'name', 'created_at'],
            filters: ['active' => fn (Builder $q, string $v) => $q->where('active', $v === '1')],
            default: 'name',
        );
    }
}
