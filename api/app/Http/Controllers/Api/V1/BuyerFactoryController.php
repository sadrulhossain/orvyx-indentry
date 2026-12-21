<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BuyerFactoryRequest;
use App\Http\Resources\Api\V1\BuyerFactoryResource;
use App\Models\Buyer;
use App\Models\BuyerFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BuyerFactoryController extends Controller
{
    /** List a buyer's factories */
    public function index(Buyer $buyer): AnonymousResourceCollection
    {
        Gate::authorize('view', $buyer);

        return BuyerFactoryResource::collection($buyer->factories);
    }

    /** Add a factory to a buyer */
    public function store(BuyerFactoryRequest $request, Buyer $buyer): JsonResponse
    {
        Gate::authorize('update', $buyer);

        return (new BuyerFactoryResource($buyer->factories()->create($request->validated())))->response()->setStatusCode(201);
    }

    /** Update a factory */
    public function update(BuyerFactoryRequest $request, BuyerFactory $factory): BuyerFactoryResource
    {
        Gate::authorize('update', $factory->buyer);
        $factory->update($request->validated());

        return new BuyerFactoryResource($factory);
    }

    /** Remove a factory */
    public function destroy(BuyerFactory $factory): Response
    {
        Gate::authorize('update', $factory->buyer);
        $factory->delete();

        return response()->noContent();
    }
}
