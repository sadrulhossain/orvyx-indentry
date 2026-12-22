<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ShipmentBatchRequest;
use App\Http\Resources\Api\V1\ShipmentBatchResource;
use App\Models\ShipmentBatch;
use App\Services\AfterShipment;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ShipmentBatchController extends Controller
{
    private const WITH = ['line.shipment', 'line.orderLine.item'];

    /**
     * List shipment batches
     *
     * `?search=` (batch number), `?sort=`, `?shipment_id=`, `?shipment_line_id=`, `?expired=1|0`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ShipmentBatch::class);

        return ShipmentBatchResource::collection(ListQuery::apply(
            ShipmentBatch::query()->with(self::WITH),
            $request,
            search: ['batch_no'],
            sortable: ['batch_no', 'qty', 'mfg_date', 'expiry_date', 'created_at'],
            filters: [
                'shipment_id' => fn (Builder $q, string $v) => $q->whereHas('line', fn ($l) => $l->where('shipment_id', (int) $v)),
                'shipment_line_id' => fn (Builder $q, string $v) => $q->where('shipment_line_id', (int) $v),
                'expired' => fn (Builder $q, string $v) => $v === '1' ? $q->whereDate('expiry_date', '<', today()) : $q->where(fn ($w) => $w->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today())),
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a batch */
    public function show(ShipmentBatch $shipmentBatch): ShipmentBatchResource
    {
        Gate::authorize('view', $shipmentBatch);

        return new ShipmentBatchResource($shipmentBatch->load(self::WITH));
    }

    /** Record a batch of a shipment line (the shipment must be booked or later; batches add up to at most the line quantity) */
    public function store(ShipmentBatchRequest $request): ShipmentBatchResource
    {
        $data = $request->validated();
        $line = AfterShipment::openLine((int) $data['shipment_line_id']);
        AfterShipment::checkBatch($line, $data['batch_no'], (string) $data['qty'], null);

        return new ShipmentBatchResource(ShipmentBatch::query()->create($data)->load(self::WITH));
    }

    /** Update a batch */
    public function update(ShipmentBatchRequest $request, ShipmentBatch $shipmentBatch): ShipmentBatchResource
    {
        $data = $request->validated();
        $shipmentBatch->loadMissing(self::WITH);
        AfterShipment::checkBatch($shipmentBatch->line, $data['batch_no'] ?? $shipmentBatch->batch_no, (string) ($data['qty'] ?? $shipmentBatch->qty), $shipmentBatch->id);
        $shipmentBatch->update($data);

        return new ShipmentBatchResource($shipmentBatch->load(self::WITH));
    }

    /** Delete a batch */
    public function destroy(ShipmentBatch $shipmentBatch): Response
    {
        Gate::authorize('delete', $shipmentBatch);
        $shipmentBatch->delete();

        return response()->noContent();
    }
}
