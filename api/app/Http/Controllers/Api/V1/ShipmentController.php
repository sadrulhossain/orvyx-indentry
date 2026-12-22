<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ShipmentRequest;
use App\Http\Requests\Api\V1\ShipmentStatusRequest;
use App\Http\Resources\Api\V1\ShipmentResource;
use App\Models\Commission;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\AfterShipment;
use App\Services\CommissionService;
use App\Services\NumberSeriesService;
use App\Services\OrderDocuments;
use App\Services\ShipmentService;
use App\Support\ListQuery;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ShipmentController extends Controller
{
    private const WITH = ['order.buyer', 'purchaseOrder', 'portOfLoading', 'portOfDischarge'];

    private const FULL = [...self::WITH, 'lines.orderLine.unit', 'documents'];

    /**
     * List shipments
     *
     * `?search=` (code, B/L or AWB number, carrier), `?sort=`, `?status=`, `?mode=`, `?order_id=`, `?overdue=1` (booked or shipped and past the ETA), `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Shipment::class);

        return ShipmentResource::collection(ListQuery::apply(
            Shipment::query()->with(self::WITH),
            $request,
            search: ['code', 'bl_awb_number', 'carrier'],
            sortable: ['code', 'status', 'etd', 'eta', 'shipped_on', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'mode' => fn (Builder $q, string $v) => $q->where('mode', $v),
                'order_id' => fn (Builder $q, string $v) => $q->where('order_id', (int) $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->whereHas('order', fn ($o) => $o->where('buyer_id', (int) $v)),
                'overdue' => fn (Builder $q, string $v) => $v === '1' ? $q->whereIn('status', ['booked', 'shipped'])->whereDate('eta', '<', today()) : $q,
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a shipment with its lines (and what is still left to ship on each) and its document checklist */
    public function show(Shipment $shipment): ShipmentResource
    {
        Gate::authorize('view', $shipment);

        return new ShipmentResource($shipment->load(self::FULL));
    }

    /**
     * Plan a shipment against a confirmed or in-progress order
     *
     * `lines` (order line, quantity) are required; the quantity of a line across live shipments cannot pass the ordered quantity plus the tolerance of the order's accepted
     * letter of credit. The document checklist starts with the standard papers (config `shipments.documents`) unless `documents` is sent.
     */
    public function store(ShipmentRequest $request, Order $order, NumberSeriesService $numbers): JsonResponse
    {
        Gate::authorize('view', $order);

        if (! in_array($order->status, ['confirmed', 'in_progress'], true)) {
            throw ValidationException::withMessages(['status' => 'A shipment is planned against a confirmed order.']);
        }

        $data = $request->validated();

        if (empty($data['lines'])) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line to ship.']);
        }

        $shipment = new Shipment;

        DB::transaction(function () use ($shipment, $order, $data, $numbers): void {
            $shipment->forceFill(['code' => $numbers->issue('shipment'), 'order_id' => $order->id, 'status' => 'planned'] + collect($data)->except(['lines', 'documents'])->all())->save();
            $this->saveLines($shipment, $data['lines']);
            $this->saveDocuments($shipment, $data['documents'] ?? $this->defaultDocuments());
        });

        return (new ShipmentResource($shipment->load(self::FULL)))->response()->setStatusCode(201);
    }

    /** Update a shipment; `lines` (planned or booked only) replaces its lines and `documents` its checklist */
    public function update(ShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($shipment, $data): void {
            $shipment->update(collect($data)->except(['lines', 'documents'])->all());

            if (isset($data['lines'])) {
                $this->saveLines($shipment, $data['lines']);
            }

            if (isset($data['documents'])) {
                $this->saveDocuments($shipment, $data['documents']);
            }
        });

        return new ShipmentResource($shipment->load(self::FULL));
    }

    /** Delete a planned shipment (a later one is cancelled instead) */
    public function destroy(Shipment $shipment): Response
    {
        Gate::authorize('delete', $shipment);
        $this->mustBe($shipment, ['planned', 'cancelled'], 'Only a planned or cancelled shipment can be deleted.');
        $shipment->delete();

        return response()->noContent();
    }

    /**
     * Move a shipment on: booked, shipped, arrived or delivered
     *
     * Booking needs lines. Shipping needs the B/L or AWB number and is checked against the order's accepted letter of credit (latest shipment date, partial shipment and
     * transhipment allowed). Once shipped, its quantities count as shipped on the order, which completes when every line is fully shipped. Papers still missing are reported
     * in `meta.missing_documents` but do not stop the move.
     */
    public function status(ShipmentStatusRequest $request, Shipment $shipment): JsonResponse
    {
        $to = $request->validated('status');
        $on = $request->validated('on') ?? today()->toDateString();
        $missing = [];

        DB::transaction(function () use ($shipment, $to, $on, &$missing): void {
            if ($to === 'booked' && ! $shipment->lines()->exists()) {
                throw ValidationException::withMessages(['status' => 'Add at least one line before booking.']);
            }

            if ($to === 'shipped') {
                $this->checkCanSail($shipment, $on);
                $missing = $shipment->documents()->where('required', true)->where('received', false)->get()->map(fn ($d) => config("shipments.documents.{$d->kind}.0", $d->kind))->all();
            }

            $shipment->update(['status' => $to] + match ($to) {
                'shipped' => ['shipped_on' => $on], 'arrived' => ['arrived_on' => $on], 'delivered' => ['delivered_on' => $on], default => [],
            });
            ShipmentService::syncOrder($shipment->order);
            CommissionService::sync($shipment);
        });

        if (in_array($to, ['shipped', 'arrived'], true)) {
            $this->notifySales($shipment, $to);
        }

        return (new ShipmentResource($shipment->load(self::FULL)))->additional(['meta' => ['missing_documents' => $missing]])->response();
    }

    /** Cancel a shipment that has not arrived; its quantities go back to the order */
    public function cancel(Shipment $shipment): ShipmentResource
    {
        Gate::authorize('update', $shipment);
        $this->mustBe($shipment, ['planned', 'booked', 'shipped'], 'Only a shipment that has not arrived can be cancelled.');

        if (Commission::query()->where('shipment_id', $shipment->id)->whereNotNull('commission_invoice_id')->exists()) {
            throw ValidationException::withMessages(['status' => 'The commission of this shipment is on a commission invoice. Cancel that invoice first.']);
        }

        DB::transaction(function () use ($shipment): void {
            $shipment->update(['status' => 'cancelled']);
            ShipmentService::syncOrder($shipment->order);
            CommissionService::sync($shipment);
        });

        return new ShipmentResource($shipment->load(self::FULL));
    }

    /** The data of the printable packing list: company, consignee, shipment particulars and the lines with quantities and packages (no prices) */
    public function document(Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);
        $shipment->load(['order.buyer.country', 'order.factory', 'portOfLoading', 'portOfDischarge', 'lines.orderLine.item', 'lines.orderLine.unit']);
        $order = $shipment->order;
        $buyer = $order->buyer;
        $consignee = $order->factory;

        return response()->json(['data' => OrderDocuments::letterhead() + [
            'bank' => null,
            'doc' => [
                'title' => 'Packing list', 'label' => $shipment->code, 'status' => $shipment->status, 'date' => ($shipment->shipped_on ?? $shipment->etd ?? today())->toDateString(), 'valid_until' => null,
                'reference' => "Order {$order->code}".($order->buyer_po_ref ? ", your PO {$order->buyer_po_ref}" : ''), 'terms' => null, 'port' => $shipment->portOfDischarge?->name,
                'delivery_note' => collect([$shipment->carrier, $shipment->vessel_or_flight, $shipment->bl_awb_number ? "B/L or AWB {$shipment->bl_awb_number}" : null, $shipment->container_numbers])->filter()->implode(' · ') ?: null,
                'shipping_term' => null, 'payment_term' => null,
                'weights' => ['gross' => $shipment->gross_weight, 'net' => $shipment->net_weight, 'volume' => $shipment->volume, 'packages' => $shipment->packages_total],
                'from' => $shipment->portOfLoading?->name, 'etd' => $shipment->etd?->toDateString(), 'eta' => $shipment->eta?->toDateString(),
            ],
            'party' => ['role' => 'Consignee', 'name' => $consignee->name ?? $buyer->name, 'address' => $consignee->address ?? $buyer->address, 'country' => $buyer->country?->name, 'attention' => null],
            'lines' => $shipment->lines->values()->map(fn ($l, $i) => ['no' => $i + 1, 'code' => $l->orderLine->item?->code, 'description' => $l->orderLine->description, 'qty' => $l->qty,
                'unit' => $l->orderLine->unit?->code, 'packages' => $l->packages, 'batch_no' => $l->batch_no, 'remark' => $l->remark]),
        ]]);
    }

    /** The checks on the order's accepted letter of credit when a shipment sails. */
    private function checkCanSail(Shipment $shipment, string $on): void
    {
        $errors = [];

        if (blank($shipment->bl_awb_number)) {
            $errors['bl_awb_number'] = 'Enter the bill of lading or air waybill number before marking the shipment shipped.';
        }

        $order = $shipment->order;
        $lc = ShipmentService::usableLc($order);

        if ($lc !== null) {
            if ($lc->latest_shipment_date !== null && $on > $lc->latest_shipment_date->toDateString()) {
                $errors['status'] = "The letter of credit {$lc->lc_number} requires shipment by {$lc->latest_shipment_date->toDateString()}.";
            } elseif (! $lc->partial_shipment_allowed && ! ShipmentService::completesOrder($order, $shipment, $shipment->lines()->pluck('qty', 'order_line_id')->map(fn ($q) => (string) $q)->all())) {
                $errors['status'] = "The letter of credit {$lc->lc_number} does not allow partial shipment: ship everything in one go.";
            } elseif ($shipment->transhipment && ! $lc->transshipment_allowed) {
                $errors['transhipment'] = "The letter of credit {$lc->lc_number} does not allow transhipment.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param list<array<string, mixed>> $lines */
    private function saveLines(Shipment $shipment, array $lines): void
    {
        if (AfterShipment::hasRecords($shipment->id)) {
            $same = $shipment->lines()->get()->map(fn ($l) => $l->order_line_id.':'.(float) $l->qty)->sort()->values()->all() === collect($lines)->map(fn ($l) => $l['order_line_id'].':'.(float) $l['qty'])->sort()->values()->all();

            if ($same) {
                foreach ($lines as $line) {
                    $shipment->lines()->where('order_line_id', $line['order_line_id'])->first()?->update(array_intersect_key($line, array_flip(['packages', 'batch_no', 'remark'])));
                }

                return;
            }

            throw ValidationException::withMessages(['lines' => 'Serial numbers or batches are recorded for this shipment. Remove them before changing its lines.']);
        }

        $shipment->lines()->delete();

        foreach ($lines as $line) {
            $shipment->lines()->create(array_intersect_key($line, array_flip(['order_line_id', 'qty', 'packages', 'batch_no', 'remark'])));
        }
    }

    /**
     * The checklist: ones with an `id` are updated, ones without added, ones left out removed.
     *
     * @param  list<array<string, mixed>>  $documents
     */
    private function saveDocuments(Shipment $shipment, array $documents): void
    {
        $keep = array_filter(array_map(fn ($d) => $d['id'] ?? null, $documents));
        $shipment->documents()->whereNotIn('id', $keep)->delete();

        foreach ($documents as $doc) {
            $fields = array_intersect_key($doc, array_flip(['kind', 'reference', 'issued_on', 'required', 'received', 'notes']));

            if (! empty($doc['id'])) {
                $shipment->documents()->whereKey($doc['id'])->update($fields);
            } else {
                $shipment->documents()->create($fields);
            }
        }
    }

    /** @return list<array{kind: string, required: bool}> */
    private function defaultDocuments(): array
    {
        $documents = [];

        foreach (config('shipments.documents') as $kind => $definition) {
            $documents[] = ['kind' => $kind, 'required' => $definition[1]];
        }

        return $documents;
    }

    private function notifySales(Shipment $shipment, string $to): void
    {
        $user = $shipment->order->salesPerson?->user;

        if ($user !== null) {
            Notify::send([$user], "shipment.{$to}", ['name' => $user->name, 'code' => $shipment->code, 'order' => $shipment->order->code], "/shipments/{$shipment->id}");
        }
    }

    /** @param list<string> $statuses */
    private function mustBe(Shipment $shipment, array $statuses, string $message): void
    {
        if (! in_array($shipment->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
