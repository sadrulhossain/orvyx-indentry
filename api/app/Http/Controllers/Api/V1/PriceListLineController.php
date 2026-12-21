<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PriceListLineRequest;
use App\Http\Resources\Api\V1\PriceListLineResource;
use App\Models\Item;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Support\Csv;
use App\Support\CsvImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PriceListLineController extends Controller
{
    /** List the lines of a price list */
    public function index(PriceList $priceList): AnonymousResourceCollection
    {
        Gate::authorize('view', $priceList);

        return PriceListLineResource::collection($priceList->lines()->with(['item', 'unit'])->get());
    }

    /** Add a price line (draft lists only) */
    public function store(PriceListLineRequest $request, PriceList $priceList): JsonResponse
    {
        $line = $priceList->lines()->create($request->validated() + ['min_qty' => 1]);

        return (new PriceListLineResource($line->load(['item', 'unit'])))->response()->setStatusCode(201);
    }

    /** Update a price line (draft lists only) */
    public function update(PriceListLineRequest $request, PriceListItem $line): PriceListLineResource
    {
        $line->update($request->validated());

        return new PriceListLineResource($line->load(['item', 'unit']));
    }

    /** Remove a price line (draft lists only) */
    public function destroy(PriceListItem $line): Response
    {
        Gate::authorize('update', $line->priceList);
        $this->mustBeDraft($line->priceList);
        $line->delete();

        return response()->noContent();
    }

    /** Export the lines of a price list as CSV (the columns the import takes) */
    public function export(PriceList $priceList): StreamedResponse
    {
        Gate::authorize('view', $priceList);

        return Csv::download($priceList->code.'-lines.csv', ['item_code', 'min_qty', 'unit_price', 'lead_time_days', 'notes'], $priceList->lines()->with('item')->lazy()->map(
            fn (PriceListItem $l) => [$l->item->code, $l->min_qty, $l->unit_price, $l->lead_time_days, $l->notes],
        ));
    }

    /**
     * Import price lines from CSV (draft lists only; all or nothing)
     *
     * Columns `item_code`, `min_qty`, `unit_price`, `lead_time_days`, `notes`. A line for an item and quantity already in the list replaces its price.
     */
    public function import(Request $request, PriceList $priceList): JsonResponse
    {
        Gate::authorize('update', $priceList);
        $this->mustBeDraft($priceList);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $report = CsvImport::run($request->file('file'), [
            'item_code' => ['required', 'string', Rule::exists('items', 'code')->whereNull('deleted_at')],
            'min_qty' => ['nullable', 'numeric', 'gt:0', 'lt:100000000000'],
            'unit_price' => ['required', 'numeric', 'gte:0', 'lt:100000000000000'],
            'lead_time_days' => ['nullable', 'integer', 'between:0,3650'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], function (array $row) use ($priceList): void {
            $item = Item::query()->where('code', $row['item_code'])->firstOrFail();

            $priceList->lines()->updateOrCreate(
                ['item_id' => $item->id, 'min_qty' => $row['min_qty'] ?: 1],
                ['unit_id' => $item->unit_id, 'unit_price' => $row['unit_price'], 'lead_time_days' => $row['lead_time_days'] ?: null, 'notes' => $row['notes'] ?: null],
            );
        });

        return response()->json(['data' => $report], $report['errors'] === [] ? 200 : 422);
    }

    private function mustBeDraft(PriceList $priceList): void
    {
        if ($priceList->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft price list can be edited. Duplicate it to make a new version.']);
        }
    }
}
