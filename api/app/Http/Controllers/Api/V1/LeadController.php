<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LeadConvertRequest;
use App\Http\Requests\Api\V1\LeadRequest;
use App\Http\Requests\Api\V1\LeadStageRequest;
use App\Http\Resources\Api\V1\LeadResource;
use App\Models\Buyer;
use App\Models\BuyerAssignment;
use App\Models\Lead;
use App\Services\NumberSeriesService;
use App\Support\Csv;
use App\Support\ListQuery;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    private const WITH = ['buyer', 'salesPerson', 'currency'];

    /**
     * List leads
     *
     * `?search=` (code, title, company), `?sort=`, `?stage=`, `?source=`, `?sales_person_id=`, `?buyer_id=`, `?open=1` (not won or lost),
     * `?overdue=1` (an activity is overdue), `?per_page=` (max 100). Each row says whether it has an overdue follow-up.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Lead::class);

        return LeadResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show a lead */
    public function show(Lead $lead): LeadResource
    {
        Gate::authorize('view', $lead);

        return new LeadResource($lead->load(self::WITH));
    }

    /** Create a lead (its code comes from the "lead" number series; it starts at stage "new") */
    public function store(LeadRequest $request, NumberSeriesService $numbers): LeadResource
    {
        $lead = Lead::query()->create($request->validated() + ['code' => $numbers->issue('lead'), 'stage' => 'new']);
        $this->notifyAssignee($lead, $request);

        return new LeadResource($lead->load(self::WITH));
    }

    /** Update a lead */
    public function update(LeadRequest $request, Lead $lead): LeadResource
    {
        $lead->fill($request->validated());
        $reassigned = $lead->isDirty('sales_person_id');
        $lead->save();

        if ($reassigned) {
            $this->notifyAssignee($lead, $request);
        }

        return new LeadResource($lead->load(self::WITH));
    }

    /** Delete a lead (soft delete; its activities and files stay) */
    public function destroy(Lead $lead): Response
    {
        Gate::authorize('delete', $lead);
        $lead->delete();

        return response()->noContent();
    }

    /** Move a lead to another stage (a lost lead needs a reason; any other stage clears it) */
    public function stage(LeadStageRequest $request, Lead $lead): LeadResource
    {
        $lead->update(['stage' => $request->validated('stage')]);
        $lead->forceFill(['lost_reason' => $lead->stage === 'lost' ? $request->validated('lost_reason') : null])->save();

        return new LeadResource($lead->load(self::WITH));
    }

    /** Convert a lead's prospect into a buyer (once): the buyer gets the company, the contact and the lead's sales person */
    public function convert(LeadConvertRequest $request, Lead $lead): LeadResource
    {
        if ($lead->buyer_id !== null) {
            throw ValidationException::withMessages(['buyer_id' => 'This lead already has a buyer.']);
        }

        if (trim((string) $lead->company_name) === '') {
            throw ValidationException::withMessages(['company_name' => 'Enter the company name before converting.']);
        }

        DB::transaction(function () use ($request, $lead): void {
            $buyer = Buyer::query()->create(['code' => $request->validated('code') ?: $this->buyerCode($lead), 'name' => $lead->company_name, 'status' => 'prospect']);

            if ($lead->contact_name) {
                $buyer->contacts()->create(['name' => $lead->contact_name, 'phone' => $lead->phone, 'email' => $lead->email, 'is_primary' => true]);
            }

            if ($lead->sales_person_id !== null) {
                BuyerAssignment::query()->create(['buyer_id' => $buyer->id, 'sales_person_id' => $lead->sales_person_id, 'assigned_on' => today()->toDateString(), 'reason' => 'Converted from lead '.$lead->code, 'assigned_by' => $request->user()->id]);
            }

            $lead->forceFill(['buyer_id' => $buyer->id, 'converted_at' => now()])->save();
        });

        return new LeadResource($lead->load(self::WITH));
    }

    /** Export leads as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Lead::class);

        return Csv::download('leads.csv', ['code', 'title', 'company', 'buyer', 'source', 'stage', 'sales_person', 'expected_value', 'currency', 'expected_close_on'], $this->query($request)->lazy()->map(
            fn (Lead $l) => [$l->code, $l->title, $l->company_name, $l->buyer?->name, $l->source, $l->stage, $l->salesPerson?->name, $l->expected_value, $l->currency?->code, $l->expected_close_on?->toDateString()],
        ));
    }

    /** @return Builder<Lead> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Lead::query()->with(self::WITH)->withCount(['activities as overdue_count' => fn (Builder $q) => $q->whereNull('done_at')->where('due_at', '<', now())]),
            $request,
            search: ['code', 'title', 'company_name'],
            sortable: ['code', 'title', 'stage', 'expected_close_on', 'created_at'],
            filters: [
                'stage' => fn (Builder $q, string $v) => $q->where('stage', $v),
                'source' => fn (Builder $q, string $v) => $q->where('source', $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->where('buyer_id', (int) $v),
                'open' => fn (Builder $q, string $v) => $v === '1' ? $q->whereNotIn('stage', ['won', 'lost']) : $q,
                'overdue' => fn (Builder $q, string $v) => $v === '1' ? $q->whereHas('activities', fn (Builder $a) => $a->whereNull('done_at')->where('due_at', '<', now())) : $q,
            ],
            default: '-created_at',
        );
    }

    private function buyerCode(Lead $lead): string
    {
        $base = 'B-'.preg_replace('/[^A-Za-z0-9]/', '', $lead->code);
        $code = $base;

        for ($n = 2; Buyer::query()->where('code', $code)->exists(); $n++) {
            $code = $base.'-'.$n;
        }

        return $code;
    }

    private function notifyAssignee(Lead $lead, Request $request): void
    {
        $user = $lead->salesPerson?->user;

        if ($user !== null && $user->id !== $request->user()?->id) {
            Notify::send([$user], 'lead.assigned', ['name' => $user->name, 'code' => $lead->code, 'title' => $lead->title], '/leads');
        }
    }
}
