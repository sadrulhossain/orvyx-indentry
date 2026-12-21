<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LeadItemRequest;
use App\Http\Resources\Api\V1\LeadItemResource;
use App\Models\Lead;
use App\Models\LeadItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class LeadItemController extends Controller
{
    /** List the items a lead asks for */
    public function index(Lead $lead): AnonymousResourceCollection
    {
        Gate::authorize('view', $lead);

        return LeadItemResource::collection($lead->items()->with(['item', 'unit'])->get());
    }

    /** Add an item to a lead */
    public function store(LeadItemRequest $request, Lead $lead): JsonResponse
    {
        $row = $lead->items()->create($request->validated());

        return (new LeadItemResource($row->load(['item', 'unit'])))->response()->setStatusCode(201);
    }

    /** Update an item of a lead */
    public function update(LeadItemRequest $request, LeadItem $leadItem): LeadItemResource
    {
        $leadItem->update($request->validated());

        return new LeadItemResource($leadItem->load(['item', 'unit']));
    }

    /** Remove an item from a lead */
    public function destroy(LeadItem $leadItem): Response
    {
        Gate::authorize('update', $leadItem->lead);
        $leadItem->delete();

        return response()->noContent();
    }
}
