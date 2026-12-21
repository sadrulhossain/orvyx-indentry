<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ActivityDoneRequest;
use App\Http\Requests\Api\V1\ActivityRequest;
use App\Http\Resources\Api\V1\ActivityResource;
use App\Models\Activity;
use App\Support\ListQuery;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ActivityController extends Controller
{
    private const WITH = ['lead', 'buyer', 'salesPerson'];

    /**
     * List activities
     *
     * `?search=` (subject), `?sort=` (default: soonest due first), `?state=open|overdue|done`, `?type=`, `?lead_id=`, `?buyer_id=`,
     * `?sales_person_id=`, `?mine=1` (assigned to the signed-in user's sales person), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Activity::class);

        $query = ListQuery::apply(
            Activity::query()->with(self::WITH),
            $request,
            search: ['subject'],
            sortable: ['due_at', 'type', 'subject', 'created_at'],
            filters: [
                'state' => fn (Builder $q, string $v) => match ($v) {
                    'done' => $q->whereNotNull('done_at'),
                    'overdue' => $q->overdue(),
                    default => $q->whereNull('done_at'),
                },
                'type' => fn (Builder $q, string $v) => $q->where('type', $v),
                'lead_id' => fn (Builder $q, string $v) => $q->where('lead_id', (int) $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->where('buyer_id', (int) $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
                'mine' => fn (Builder $q, string $v) => $v === '1' ? $q->whereHas('salesPerson', fn (Builder $s) => $s->where('user_id', $request->user()->id)) : $q,
            ],
            default: 'due_at',
        );

        return ActivityResource::collection($query->paginate(ListQuery::perPage($request)));
    }

    /** Show an activity */
    public function show(Activity $activity): ActivityResource
    {
        Gate::authorize('view', $activity);

        return new ActivityResource($activity->load(self::WITH));
    }

    /** Create an activity (the assigned sales person is notified) */
    public function store(ActivityRequest $request): ActivityResource
    {
        $activity = Activity::query()->create($request->validated());
        $this->notifyAssignee($activity, $request);

        return new ActivityResource($activity->load(self::WITH));
    }

    /** Update an activity */
    public function update(ActivityRequest $request, Activity $activity): ActivityResource
    {
        $activity->fill($request->validated());
        $reassigned = $activity->isDirty('sales_person_id');
        $activity->save();

        if ($reassigned) {
            $this->notifyAssignee($activity, $request);
        }

        return new ActivityResource($activity->load(self::WITH));
    }

    /** Delete an activity */
    public function destroy(Activity $activity): Response
    {
        Gate::authorize('delete', $activity);
        $activity->delete();

        return response()->noContent();
    }

    /** Mark an activity done; `follow_up_at` plans the next one on the same lead or buyer */
    public function done(ActivityDoneRequest $request, Activity $activity): ActivityResource
    {
        $data = $request->validated();
        $activity->forceFill(['done_at' => $activity->done_at ?? now(), 'outcome' => $data['outcome'] ?? $activity->outcome])->save();
        $next = null;

        if (! empty($data['follow_up_at'])) {
            $next = Activity::query()->create([
                'type' => $activity->type, 'subject' => $data['follow_up_subject'] ?? 'Follow up: '.$activity->subject, 'lead_id' => $activity->lead_id,
                'buyer_id' => $activity->buyer_id, 'sales_person_id' => $activity->sales_person_id, 'due_at' => $data['follow_up_at'],
            ]);
        }

        return (new ActivityResource($activity->load(self::WITH)))->additional(['meta' => ['follow_up_id' => $next?->id]]);
    }

    private function notifyAssignee(Activity $activity, Request $request): void
    {
        $user = $activity->salesPerson?->user;

        if ($user !== null && $user->id !== $request->user()?->id) {
            Notify::send([$user], 'activity.assigned', [
                'name' => $user->name, 'subject' => $activity->subject, 'type' => $activity->type, 'due' => $activity->due_at->format('Y-m-d H:i'),
            ], '/activities');
        }
    }
}
