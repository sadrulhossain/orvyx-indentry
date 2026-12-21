<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchaseOrderRequest;
use App\Http\Resources\Api\V1\PurchaseOrderResource;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Services\CurrencyConverter;
use App\Services\NumberSeriesService;
use App\Services\OrderDocuments;
use App\Services\QuotationCalculator;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    private const WITH = ['order.buyer', 'order.currency', 'principal', 'currency'];

    /**
     * List purchase orders
     *
     * `?search=` (code), `?sort=`, `?status=`, `?order_id=`, `?principal_id=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return PurchaseOrderResource::collection(ListQuery::apply(
            PurchaseOrder::query()->with(self::WITH),
            $request,
            search: ['code'],
            sortable: ['code', 'status', 'po_date', 'total', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'order_id' => fn (Builder $q, string $v) => $q->where('order_id', (int) $v),
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a purchase order with its lines */
    public function show(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        Gate::authorize('view', $purchaseOrder);

        return new PurchaseOrderResource($purchaseOrder->load([...self::WITH, 'lines']));
    }

    /**
     * Make a draft purchase order from a confirmed order
     *
     * The lines are the order's. Each price is the order line's cost converted into the purchase order's currency (`currency_id`, else the
     * currency the costs are in, else the order's); a line with no cost, or no rate to convert it, starts at 0 and has to be filled in before issuing.
     */
    public function store(PurchaseOrderRequest $request, Order $order, NumberSeriesService $numbers): JsonResponse
    {
        Gate::authorize('view', $order);

        if (! in_array($order->status, ['confirmed', 'in_progress'], true)) {
            throw ValidationException::withMessages(['status' => 'A purchase order is made from a confirmed order.']);
        }

        $data = $request->validated();
        $order->load('lines');
        $currencyId = $data['currency_id'] ?? $order->lines->firstWhere('cost_currency_id', '!=', null)->cost_currency_id ?? $order->currency_id;
        $po = new PurchaseOrder;

        DB::transaction(function () use ($po, $order, $data, $currencyId, $numbers): void {
            $po->forceFill([
                'code' => $numbers->issue('purchase_order'), 'order_id' => $order->id, 'principal_id' => $data['principal_id'], 'status' => 'draft', 'currency_id' => $currencyId,
                'po_date' => $data['po_date'] ?? today()->toDateString(), 'payment_term_id' => $data['payment_term_id'] ?? null, 'shipping_term_id' => $data['shipping_term_id'] ?? $order->shipping_term_id,
                'terms' => $data['terms'] ?? null, 'notes' => $data['notes'] ?? null,
            ])->save();

            foreach ($order->lines as $line) {
                $price = $line->cost_price === null || $line->cost_currency_id === null ? null
                    : CurrencyConverter::convert((string) $line->cost_price, $line->cost_currency_id, (int) $currencyId, $order->order_date->toDateString(), 4);
                $po->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'lead_time_days']) + ['order_line_id' => $line->id, 'unit_price' => $price ?? 0, 'line_total' => 0]);
            }

            $this->recalculate($po);
        });

        return (new PurchaseOrderResource($po->load([...self::WITH, 'lines'])))->response()->setStatusCode(201);
    }

    /** Update a draft purchase order (sending `lines` changes the quantity, price, text and delivery time of those lines) */
    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        $data = $request->validated();
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        DB::transaction(function () use ($purchaseOrder, $data, $lines): void {
            $purchaseOrder->update($data);

            foreach ($lines as $line) {
                $purchaseOrder->lines()->whereKey($line['id'])->update(array_intersect_key($line, array_flip(['description', 'qty', 'unit_price', 'lead_time_days'])));
            }

            $this->recalculate($purchaseOrder);
        });

        return new PurchaseOrderResource($purchaseOrder->load([...self::WITH, 'lines']));
    }

    /** Delete a draft purchase order */
    public function destroy(PurchaseOrder $purchaseOrder): Response
    {
        Gate::authorize('update', $purchaseOrder);
        $this->mustBe($purchaseOrder, ['draft'], 'Only a draft purchase order can be deleted. Cancel it instead.');
        $purchaseOrder->delete();

        return response()->noContent();
    }

    /** Issue a draft to the principal: every line needs a price, and the order moves to "in progress" */
    public function issue(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        Gate::authorize('issue', $purchaseOrder);
        $this->mustBe($purchaseOrder, ['draft'], 'Only a draft purchase order can be issued.');

        if (! $purchaseOrder->lines()->exists() || $purchaseOrder->lines()->where('unit_price', '<=', 0)->exists()) {
            throw ValidationException::withMessages(['lines' => 'Every line needs a price before the purchase order is issued.']);
        }

        DB::transaction(function () use ($purchaseOrder): void {
            $purchaseOrder->update(['status' => 'issued', 'issued_at' => now()]);
            $purchaseOrder->order()->where('status', 'confirmed')->update(['status' => 'in_progress']);
        });

        return new PurchaseOrderResource($purchaseOrder->load([...self::WITH, 'lines']));
    }

    /** Record that the principal confirmed an issued purchase order */
    public function acknowledge(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        Gate::authorize('update', $purchaseOrder);
        $this->mustBe($purchaseOrder, ['issued'], 'Only an issued purchase order can be acknowledged.');
        $purchaseOrder->update(['status' => 'acknowledged', 'acknowledged_at' => now()]);

        return new PurchaseOrderResource($purchaseOrder->load([...self::WITH, 'lines']));
    }

    /** Cancel a draft or issued purchase order (one the principal has acknowledged stays) */
    public function cancel(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        Gate::authorize('update', $purchaseOrder);
        $this->mustBe($purchaseOrder, ['draft', 'issued'], 'Only a draft or issued purchase order can be cancelled.');
        $purchaseOrder->update(['status' => 'cancelled']);

        return new PurchaseOrderResource($purchaseOrder->load([...self::WITH, 'lines']));
    }

    /** The data of the printable document: company, the principal, our order reference, lines and total */
    public function document(PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('view', $purchaseOrder);
        $purchaseOrder->load(['currency', 'paymentTerm', 'shippingTerm', 'principal.country', 'order', 'lines.item', 'lines.unit']);
        $principal = $purchaseOrder->principal;

        return response()->json(['data' => OrderDocuments::letterhead() + [
            'bank' => null,
            'doc' => [
                'title' => 'Purchase order', 'label' => $purchaseOrder->code, 'status' => $purchaseOrder->status, 'date' => $purchaseOrder->po_date->toDateString(), 'valid_until' => null,
                'reference' => "Our order {$purchaseOrder->order->code}", 'currency' => $purchaseOrder->currency->code, 'decimals' => $purchaseOrder->currency->decimals ?? 2,
                'terms' => $purchaseOrder->terms, 'payment_term' => $purchaseOrder->paymentTerm?->name, 'shipping_term' => $purchaseOrder->shippingTerm?->name, 'port' => null, 'delivery_note' => null,
                'subtotal' => $purchaseOrder->total, 'discount_amount' => '0.00', 'tax_percent' => '0.00', 'tax_amount' => '0.00', 'total' => $purchaseOrder->total,
            ],
            'party' => ['role' => 'To', 'name' => $principal->name, 'address' => $principal->address, 'country' => $principal->country?->name, 'attention' => null],
            'lines' => $purchaseOrder->lines->map(fn ($l) => ['no' => $l->sort, 'code' => $l->item?->code, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit?->code,
                'unit_price' => $l->unit_price, 'discount_percent' => '0.00', 'line_total' => $l->line_total])->values(),
        ]]);
    }

    private function recalculate(PurchaseOrder $po): void
    {
        $decimals = (int) ($po->currency()->value('decimals') ?? 2);
        $lines = $po->lines()->get();
        $totals = QuotationCalculator::totals($lines->map(fn ($l) => ['qty' => $l->qty, 'unit_price' => $l->unit_price, 'discount_percent' => 0])->all(), $decimals);

        foreach ($lines->values() as $i => $line) {
            $line->update(['line_total' => $totals['lines'][$i]]);
        }

        $po->update(['total' => $totals['total']]);
    }

    /** @param list<string> $statuses */
    private function mustBe(PurchaseOrder $po, array $statuses, string $message): void
    {
        if (! in_array($po->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
