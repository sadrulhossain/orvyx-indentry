<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BuyerAssignmentRequest;
use App\Http\Resources\Api\V1\BuyerAssignmentResource;
use App\Models\Buyer;
use App\Models\BuyerAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BuyerAssignmentController extends Controller
{
    /** A buyer's assignment history, newest first (the open row is the current sales person) */
    public function index(Buyer $buyer): AnonymousResourceCollection
    {
        Gate::authorize('view', $buyer);

        return BuyerAssignmentResource::collection($buyer->assignments()->with(['salesPerson', 'assignedBy'])->get());
    }

    /** Assign a buyer to a sales person (only while nobody has it; otherwise use transfer) */
    public function store(BuyerAssignmentRequest $request, Buyer $buyer): JsonResponse
    {
        $assignment = DB::transaction(function () use ($request, $buyer): BuyerAssignment {
            Buyer::query()->whereKey($buyer->id)->lockForUpdate()->first();

            if ($buyer->currentAssignment()->exists()) {
                throw ValidationException::withMessages(['sales_person_id' => 'This buyer already has a sales person. Use transfer.']);
            }

            return $this->open($request, $buyer);
        });

        return (new BuyerAssignmentResource($assignment->load(['salesPerson', 'assignedBy'])))->response()->setStatusCode(201);
    }

    /**
     * Transfer a buyer to another sales person
     *
     * Closes the current assignment on `date` (today by default) and opens the new one the same day; the old row stays in the history.
     * A reason is required.
     */
    public function transfer(BuyerAssignmentRequest $request, Buyer $buyer): JsonResponse
    {
        $assignment = DB::transaction(function () use ($request, $buyer): BuyerAssignment {
            Buyer::query()->whereKey($buyer->id)->lockForUpdate()->first();
            $current = $buyer->currentAssignment()->first();
            $date = $request->validated('date', now()->toDateString());

            if ($current === null) {
                throw ValidationException::withMessages(['sales_person_id' => 'This buyer has no sales person yet. Use assign.']);
            }

            if ($current->sales_person_id === (int) $request->validated('sales_person_id')) {
                throw ValidationException::withMessages(['sales_person_id' => 'The buyer already belongs to this sales person.']);
            }

            if ($date < $current->assigned_on->toDateString()) {
                throw ValidationException::withMessages(['date' => 'The transfer cannot be dated before the current assignment started on '.$current->assigned_on->toDateString().'.']);
            }

            $current->update(['ended_on' => $date]);

            return $this->open($request, $buyer);
        });

        return (new BuyerAssignmentResource($assignment->load(['salesPerson', 'assignedBy'])))->response()->setStatusCode(201);
    }

    private function open(BuyerAssignmentRequest $request, Buyer $buyer): BuyerAssignment
    {
        return $buyer->assignments()->create([
            'sales_person_id' => $request->validated('sales_person_id'),
            'assigned_on' => $request->validated('date', now()->toDateString()),
            'reason' => $request->validated('reason'),
            'assigned_by' => $request->user()?->getAuthIdentifier(),
        ]);
    }
}
