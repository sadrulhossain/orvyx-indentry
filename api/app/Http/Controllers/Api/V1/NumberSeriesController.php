<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateNumberSeriesRequest;
use App\Http\Resources\Api\V1\NumberSeriesResource;
use App\Models\NumberSeries;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class NumberSeriesController extends Controller
{
    /** List number series (one per document type) */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', NumberSeries::class);

        return NumberSeriesResource::collection(NumberSeries::query()->orderBy('id')->paginate(50));
    }

    /** Show a number series */
    public function show(NumberSeries $numberSeries): NumberSeriesResource
    {
        Gate::authorize('view', $numberSeries);

        return new NumberSeriesResource($numberSeries);
    }

    /** Update a number series (prefix, year reset, padding; the next number can only be raised) */
    public function update(UpdateNumberSeriesRequest $request, NumberSeries $numberSeries): NumberSeriesResource
    {
        $numberSeries->update($request->validated());

        return new NumberSeriesResource($numberSeries);
    }
}
