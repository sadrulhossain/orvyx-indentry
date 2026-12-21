<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BuyerRequest;
use App\Http\Resources\Api\V1\BuyerResource;
use App\Models\Buyer;
use App\Support\Csv;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuyerController extends Controller
{
    /**
     * List buyers
     *
     * `?search=` (code, name), `?sort=`, `?status=`, `?country_id=`, `?buyer_category_id=`, `?sales_person_id=`
     * (current assignment), `?assigned=no` (buyers nobody looks after), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Buyer::class);

        return BuyerResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show a buyer */
    public function show(Buyer $buyer): BuyerResource
    {
        Gate::authorize('view', $buyer);

        return new BuyerResource($buyer->load(['category', 'country', 'currentAssignment.salesPerson', 'contacts']));
    }

    /** Create a buyer */
    public function store(BuyerRequest $request): BuyerResource
    {
        return new BuyerResource(Buyer::query()->create($request->validated())->load(['category', 'country']));
    }

    /** Update a buyer */
    public function update(BuyerRequest $request, Buyer $buyer): BuyerResource
    {
        $buyer->update($request->validated());

        return new BuyerResource($buyer->load(['category', 'country', 'currentAssignment.salesPerson', 'contacts']));
    }

    /** Delete a buyer (soft delete; its history and files stay) */
    public function destroy(Buyer $buyer): Response
    {
        Gate::authorize('delete', $buyer);
        $buyer->delete();

        return response()->noContent();
    }

    /** Export buyers as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Buyer::class);

        return Csv::download('buyers.csv', ['code', 'name', 'category', 'country', 'status', 'sales_person', 'primary_contact', 'phone', 'email', 'address'], $this->query($request)->lazy()->map(function (Buyer $b): array {
            $primary = $b->contacts->firstWhere('is_primary', true);

            return [$b->code, $b->name, $b->category?->name, $b->country?->code, $b->status, $b->currentAssignment?->salesPerson->name, $primary?->name, $primary?->phone, $primary?->email, $b->address];
        }));
    }

    /** @return Builder<Buyer> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Buyer::query()->with(['category', 'country', 'currentAssignment.salesPerson', 'contacts']),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name', 'status', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'country_id' => fn (Builder $q, string $v) => $q->where('country_id', (int) $v),
                'buyer_category_id' => fn (Builder $q, string $v) => $q->where('buyer_category_id', (int) $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->whereHas('currentAssignment', fn (Builder $a) => $a->where('sales_person_id', (int) $v)),
                'assigned' => fn (Builder $q, string $v) => $v === 'no' ? $q->whereDoesntHave('currentAssignment') : $q->whereHas('currentAssignment'),
            ],
            default: 'name',
        );
    }
}
