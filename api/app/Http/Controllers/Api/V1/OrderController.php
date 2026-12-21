<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\OrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\Quotation;
use App\Services\NumberSeriesService;
use App\Services\OrderDocuments;
use App\Services\QuotationCalculator;
use App\Support\Csv;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    private const WITH = ['buyer', 'principal', 'salesPerson', 'currency', 'quotation'];

    /**
     * List orders
     *
     * `?search=` (code, buyer's PO reference), `?sort=`, `?status=`, `?buyer_id=`, `?sales_person_id=`, `?quotation_id=`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show an order with its lines, proforma invoices, purchase orders and letters of credit */
    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($this->loaded($order));
    }

    /** Create a draft order by hand (the code comes from the "order" series); most orders are made from an accepted quotation */
    public function store(OrderRequest $request, NumberSeriesService $numbers): OrderResource
    {
        $order = new Order;

        DB::transaction(function () use ($order, $request, $numbers): void {
            $order->forceFill(['code' => $numbers->issue('order'), 'status' => 'draft', 'order_date' => $request->validated('order_date') ?? today()->toDateString()]);
            $this->persist($order, $request->validated());
        });

        return new OrderResource($this->loaded($order));
    }

    /**
     * Update a draft or confirmed order (sending `lines` replaces them)
     *
     * A draft proforma invoice is refreshed to match; an issued one is cancelled, because what the buyer holds no longer matches.
     * `meta.proforma_invoices_cancelled` says how many.
     */
    public function update(OrderRequest $request, Order $order): OrderResource
    {
        $cancelled = DB::transaction(function () use ($order, $request): int {
            $this->persist($order, $request->validated());

            return OrderDocuments::refreshProformas($order);
        });

        return (new OrderResource($this->loaded($order)))->additional(['meta' => ['proforma_invoices_cancelled' => $cancelled]]);
    }

    /** Delete a draft order */
    public function destroy(Order $order): Response
    {
        Gate::authorize('delete', $order);
        $this->mustBe($order, ['draft'], 'Only a draft order can be deleted. Cancel it instead.');
        $order->delete();

        return response()->noContent();
    }

    /** Confirm a draft order: it needs lines, and for a letter-of-credit payment term an accepted letter of credit */
    public function confirm(Order $order): OrderResource
    {
        Gate::authorize('confirm', $order);
        $this->mustBe($order, ['draft'], 'Only a draft order can be confirmed.');

        if (! $order->lines()->exists()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line before confirming.']);
        }

        if (OrderDocuments::requiresLc($order) && ! OrderDocuments::hasUsableLc($order)) {
            throw ValidationException::withMessages(['letter_of_credit' => 'This order is paid by letter of credit. Record the buyer\'s letter of credit and mark it accepted first.']);
        }

        $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);

        return new OrderResource($this->loaded($order));
    }

    /** Cancel a draft or confirmed order and its proforma invoices (purchase orders already issued must be cancelled first) */
    public function cancel(Order $order): OrderResource
    {
        Gate::authorize('confirm', $order);
        $this->mustBe($order, ['draft', 'confirmed'], 'Only a draft or confirmed order can be cancelled.');

        if ($order->purchaseOrders()->whereIn('status', ['issued', 'acknowledged'])->exists()) {
            throw ValidationException::withMessages(['status' => 'Cancel the issued purchase orders first.']);
        }

        DB::transaction(function () use ($order): void {
            $order->proformaInvoices()->whereIn('status', ['draft', 'issued'])->update(['status' => 'cancelled']);
            $order->purchaseOrders()->where('status', 'draft')->update(['status' => 'cancelled']);
            $order->update(['status' => 'cancelled']);
        });

        return new OrderResource($this->loaded($order));
    }

    /** Create a draft order from an accepted quotation: its buyer, terms and lines (with their cost) are copied and the two stay linked */
    public function fromQuotation(Request $request, Quotation $quotation, NumberSeriesService $numbers): JsonResponse
    {
        Gate::authorize('view', $quotation);
        Gate::authorize('create', Order::class);

        if ($quotation->status !== 'accepted' || ! $quotation->is_current) {
            throw ValidationException::withMessages(['status' => 'Only the current revision of an accepted quotation can become an order.']);
        }

        if (Order::query()->where('quotation_id', $quotation->id)->where('status', '<>', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['quotation_id' => 'This quotation already has an order.']);
        }

        $order = new Order;
        DB::transaction(function () use ($order, $quotation, $numbers): void {
            $order->forceFill(['code' => $numbers->issue('order'), 'status' => 'draft', 'order_date' => today()->toDateString(), 'quotation_id' => $quotation->id]);
            $order->fill($quotation->only(['buyer_id', 'buyer_factory_id', 'principal_id', 'sales_person_id', 'currency_id', 'payment_term_id', 'shipping_term_id', 'port_id',
                'delivery_note', 'terms', 'discount_amount', 'tax_percent']))->save();

            foreach ($quotation->lines as $line) {
                $order->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total', 'lead_time_days', 'cost_price', 'cost_currency_id']));
            }

            $this->recalculate($order);
        });

        return (new OrderResource($this->loaded($order)))->response()->setStatusCode(201);
    }

    /** Export orders as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Order::class);

        return Csv::download('orders.csv', ['code', 'buyer', 'buyer_po_ref', 'status', 'order_date', 'currency', 'total', 'sales_person'], $this->query($request)->lazy()->map(
            fn (Order $o) => [$o->code, $o->buyer->name, $o->buyer_po_ref, $o->status, $o->order_date->toDateString(), $o->currency->code, $o->total, $o->salesPerson?->name],
        ));
    }

    /** @return Builder<Order> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Order::query()->with(self::WITH)->withCount('lines'),
            $request,
            search: ['code', 'buyer_po_ref'],
            sortable: ['code', 'status', 'order_date', 'total', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->where('buyer_id', (int) $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
                'quotation_id' => fn (Builder $q, string $v) => $q->where('quotation_id', (int) $v),
            ],
            default: '-created_at',
        );
    }

    /** @param array<string, mixed> $data */
    private function persist(Order $order, array $data): void
    {
        $lines = $data['lines'] ?? null;
        unset($data['lines']);
        $order->fill($data)->save();

        if ($lines !== null) {
            $this->syncLines($order, $lines, (bool) request()->user()?->can('viewCost', Order::class));
        }

        $this->recalculate($order);
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function syncLines(Order $order, array $lines, bool $canCost): void
    {
        $existing = $order->lines()->get()->keyBy('id');
        $keep = [];

        foreach (array_values($lines) as $i => $line) {
            $row = $existing->get((int) ($line['id'] ?? 0));
            $values = [
                'sort' => $i + 1, 'item_id' => $line['item_id'] ?? null, 'description' => $line['description'], 'qty' => $line['qty'], 'unit_id' => $line['unit_id'] ?? null,
                'unit_price' => $line['unit_price'], 'discount_percent' => $line['discount_percent'] ?? 0, 'lead_time_days' => $line['lead_time_days'] ?? null,
            ];

            // Without the cost permission the cost fields are neither read nor wiped.
            if ($canCost) {
                $values += ['cost_price' => $line['cost_price'] ?? null, 'cost_currency_id' => ($line['cost_price'] ?? null) === null ? null : ($line['cost_currency_id'] ?? null)];
            }

            if ($row !== null) {
                $row->update($values);
                $keep[] = $row->id;
            } else {
                $keep[] = $order->lines()->create($values + ['line_total' => 0])->id;
            }
        }

        $order->lines()->whereNotIn('id', $keep)->delete();
    }

    private function recalculate(Order $order): void
    {
        $decimals = $order->currency()->value('decimals') ?? 2;
        $lines = $order->lines()->get();
        $totals = QuotationCalculator::totals($lines->map(fn ($l) => ['qty' => $l->qty, 'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent])->all(), (int) $decimals, $order->discount_amount ?? 0, $order->tax_percent ?? 0);

        foreach ($lines->values() as $i => $line) {
            $line->update(['line_total' => $totals['lines'][$i]]);
        }

        $order->update(['subtotal' => $totals['subtotal'], 'discount_amount' => $totals['discount_amount'], 'tax_amount' => $totals['tax_amount'], 'total' => $totals['total']]);
    }

    /** @param list<string> $statuses */
    private function mustBe(Order $order, array $statuses, string $message): void
    {
        if (! in_array($order->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function loaded(Order $order): Order
    {
        return $order->load([...self::WITH, 'paymentTerm', 'lines.item', 'lines.unit', 'proformaInvoices', 'purchaseOrders.currency', 'purchaseOrders.principal', 'lettersOfCredit', 'shipments'])->loadCount('lines');
    }
}
