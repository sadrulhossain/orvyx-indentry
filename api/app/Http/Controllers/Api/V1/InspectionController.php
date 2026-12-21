<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InspectionCompleteRequest;
use App\Http\Requests\Api\V1\InspectionRequest;
use App\Http\Resources\Api\V1\InspectionResource;
use App\Models\Activity;
use App\Models\Inspection;
use App\Services\NumberSeriesService;
use App\Support\ListQuery;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InspectionController extends Controller
{
    private const WITH = ['quotation', 'buyer', 'principal', 'factory', 'lines'];

    /**
     * List inspections
     *
     * `?search=` (code, inspector, location), `?sort=`, `?status=`, `?type=`, `?result=`, `?buyer_id=`, `?quotation_id=`,
     * `?upcoming=1` (planned within the next 14 days, or overdue), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Inspection::class);

        return InspectionResource::collection(ListQuery::apply(
            Inspection::query()->with(['quotation', 'buyer', 'principal', 'factory']),
            $request,
            search: ['code', 'inspector_name', 'location'],
            sortable: ['code', 'type', 'status', 'result', 'scheduled_on', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'type' => fn (Builder $q, string $v) => $q->where('type', $v),
                'result' => fn (Builder $q, string $v) => $q->where('result', $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->where('buyer_id', (int) $v),
                'quotation_id' => fn (Builder $q, string $v) => $q->where('quotation_id', (int) $v),
                'upcoming' => fn (Builder $q, string $v) => $v === '1' ? $q->where('status', 'planned')->whereDate('scheduled_on', '<=', today()->addDays(config('approvals.upcoming_days'))) : $q,
            ],
            default: '-scheduled_on',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show an inspection with its checklist */
    public function show(Inspection $inspection): InspectionResource
    {
        Gate::authorize('view', $inspection);

        return new InspectionResource($inspection->load(self::WITH));
    }

    /** Plan an inspection (its code comes from the "inspection" series; `lines` is the optional checklist) */
    public function store(InspectionRequest $request, NumberSeriesService $numbers): InspectionResource
    {
        $data = $request->validated();
        $inspection = new Inspection;

        DB::transaction(function () use ($inspection, $data, $numbers): void {
            $inspection->forceFill(['code' => $numbers->issue('inspection'), 'status' => 'planned']);
            $this->persist($inspection, $data);
        });

        return new InspectionResource($inspection->load(self::WITH));
    }

    /** Update a planned inspection (sending `lines` replaces the checklist) */
    public function update(InspectionRequest $request, Inspection $inspection): InspectionResource
    {
        DB::transaction(fn () => $this->persist($inspection, $request->validated()));

        return new InspectionResource($inspection->load(self::WITH));
    }

    /** Delete a planned or cancelled inspection */
    public function destroy(Inspection $inspection): Response
    {
        Gate::authorize('delete', $inspection);

        if ($inspection->status === 'done') {
            throw ValidationException::withMessages(['status' => 'A completed inspection is kept as a record.']);
        }

        $inspection->delete();

        return response()->noContent();
    }

    /** Record the result of a planned inspection; a failed one creates a follow-up task for the quotation's sales person */
    public function complete(InspectionCompleteRequest $request, Inspection $inspection): InspectionResource
    {
        $this->mustBePlanned($inspection);
        $data = $request->validated();

        DB::transaction(function () use ($inspection, $data, $request): void {
            $inspection->update([
                'status' => 'done', 'result' => $data['result'], 'completed_on' => $data['completed_on'] ?? today()->toDateString(),
                'findings' => $data['findings'] ?? $inspection->findings,
            ]);

            if ($data['result'] === 'failed') {
                $this->followUp($inspection, $request);
            }
        });

        return new InspectionResource($inspection->load(self::WITH));
    }

    /** Cancel a planned inspection */
    public function cancel(Inspection $inspection): InspectionResource
    {
        Gate::authorize('update', $inspection);
        $this->mustBePlanned($inspection);
        $inspection->update(['status' => 'cancelled']);

        return new InspectionResource($inspection->load(self::WITH));
    }

    /** @param array<string, mixed> $data */
    private function persist(Inspection $inspection, array $data): void
    {
        $lines = $data['lines'] ?? null;
        unset($data['lines']);
        $inspection->fill($data)->save();

        if ($lines !== null) {
            $inspection->lines()->delete();
            $inspection->lines()->createMany(array_map(fn (array $l) => array_intersect_key($l, array_flip(['description', 'qty_inspected', 'qty_accepted', 'qty_rejected', 'remark'])), $lines));
        }
    }

    private function mustBePlanned(Inspection $inspection): void
    {
        if ($inspection->status !== 'planned') {
            throw ValidationException::withMessages(['status' => 'Only a planned inspection can be completed or cancelled.']);
        }
    }

    /** A task for whoever owns the quotation (or its lead), due tomorrow, so a failed inspection is not forgotten. */
    private function followUp(Inspection $inspection, Request $request): void
    {
        $quotation = $inspection->quotation;
        $activity = Activity::query()->create([
            'type' => 'task', 'subject' => "Resolve failed inspection {$inspection->code}", 'lead_id' => $quotation?->lead_id, 'buyer_id' => $inspection->buyer_id,
            'sales_person_id' => $quotation?->sales_person_id, 'due_at' => today()->addDay()->setTime(10, 0),
            'notes' => $inspection->findings,
        ]);
        $user = $activity->salesPerson?->user;

        if ($user !== null && $user->id !== $request->user()?->id) {
            Notify::send([$user], 'activity.assigned', [
                'name' => $user->name, 'subject' => $activity->subject, 'type' => $activity->type, 'due' => $activity->due_at->format('Y-m-d H:i'),
            ], '/activities');
        }
    }
}
