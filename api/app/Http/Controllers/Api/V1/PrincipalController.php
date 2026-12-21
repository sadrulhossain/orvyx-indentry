<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PrincipalRequest;
use App\Http\Resources\Api\V1\PrincipalResource;
use App\Models\Principal;
use App\Support\Csv;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrincipalController extends Controller
{
    /**
     * List principals
     *
     * `?search=` (code, name), `?sort=`, `?status=`, `?country_id=`, `?pi_required=1|0`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Principal::class);

        return PrincipalResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show a principal */
    public function show(Principal $principal): PrincipalResource
    {
        Gate::authorize('view', $principal);

        return new PrincipalResource($principal->load(['country', 'contacts']));
    }

    /** Create a principal */
    public function store(PrincipalRequest $request): PrincipalResource
    {
        return new PrincipalResource(Principal::query()->create($request->validated())->load('country'));
    }

    /** Update a principal */
    public function update(PrincipalRequest $request, Principal $principal): PrincipalResource
    {
        $principal->update($request->validated());

        return new PrincipalResource($principal->load(['country', 'contacts']));
    }

    /** Delete a principal (soft delete; its files stay) */
    public function destroy(Principal $principal): Response
    {
        Gate::authorize('delete', $principal);
        $principal->delete();

        return response()->noContent();
    }

    /** Export principals as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Principal::class);

        return Csv::download('principals.csv', ['code', 'name', 'country', 'status', 'rating', 'pi_required', 'default_pi_format', 'bb_permission_number', 'bb_permission_expires_on', 'primary_contact', 'address'], $this->query($request)->lazy()->map(fn (Principal $p) => [
            $p->code, $p->name, $p->country?->code, $p->status, $p->rating, $p->pi_required ? 'yes' : 'no', $p->default_pi_format,
            $p->bb_permission_number, $p->bb_permission_expires_on?->toDateString(), $p->contacts->firstWhere('is_primary', true)?->name, $p->address,
        ]));
    }

    /** @return Builder<Principal> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Principal::query()->with(['country', 'contacts']),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name', 'status', 'rating', 'bb_permission_expires_on', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'country_id' => fn (Builder $q, string $v) => $q->where('country_id', (int) $v),
                'pi_required' => fn (Builder $q, string $v) => $q->where('pi_required', $v === '1'),
            ],
            default: 'name',
        );
    }
}
