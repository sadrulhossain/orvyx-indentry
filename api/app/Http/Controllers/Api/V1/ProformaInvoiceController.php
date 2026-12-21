<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ProformaInvoiceRequest;
use App\Http\Resources\Api\V1\ProformaInvoiceResource;
use App\Models\Order;
use App\Models\ProformaInvoice;
use App\Services\NumberSeriesService;
use App\Services\OrderDocuments;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProformaInvoiceController extends Controller
{
    private const WITH = ['order.buyer', 'currency'];

    /**
     * List proforma invoices
     *
     * `?search=` (code), `?sort=`, `?status=`, `?order_id=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ProformaInvoice::class);

        return ProformaInvoiceResource::collection(ListQuery::apply(
            ProformaInvoice::query()->with(self::WITH),
            $request,
            search: ['code'],
            sortable: ['code', 'status', 'pi_date', 'total', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'order_id' => fn (Builder $q, string $v) => $q->where('order_id', (int) $v),
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a proforma invoice with its lines */
    public function show(ProformaInvoice $proformaInvoice): ProformaInvoiceResource
    {
        Gate::authorize('view', $proformaInvoice);

        return new ProformaInvoiceResource($proformaInvoice->load([...self::WITH, 'lines']));
    }

    /** Make a draft proforma invoice from a confirmed order (one live invoice per order; the lines and figures are copied from the order) */
    public function store(Request $request, Order $order, NumberSeriesService $numbers): JsonResponse
    {
        Gate::authorize('view', $order);
        Gate::authorize('create', ProformaInvoice::class);

        if (! in_array($order->status, ['confirmed', 'in_progress'], true)) {
            throw ValidationException::withMessages(['status' => 'A proforma invoice is made from a confirmed order.']);
        }

        if ($order->proformaInvoices()->where('status', '<>', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['order_id' => 'This order already has a proforma invoice. Cancel it first to make another.']);
        }

        $pi = new ProformaInvoice;
        DB::transaction(function () use ($pi, $order, $numbers): void {
            $pi->forceFill([
                'code' => $numbers->issue('proforma_invoice'), 'order_id' => $order->id, 'status' => 'draft', 'pi_date' => today()->toDateString(),
                'valid_until' => today()->addDays(config('orders.pi_validity_days'))->toDateString(), 'payment_term_id' => $order->payment_term_id, 'terms' => $order->terms,
            ]);
            OrderDocuments::fillProforma($order, $pi);
        });

        return (new ProformaInvoiceResource($pi->load([...self::WITH, 'lines'])))->response()->setStatusCode(201);
    }

    /** Update a draft proforma invoice */
    public function update(ProformaInvoiceRequest $request, ProformaInvoice $proformaInvoice): ProformaInvoiceResource
    {
        $proformaInvoice->update($request->validated());

        return new ProformaInvoiceResource($proformaInvoice->load([...self::WITH, 'lines']));
    }

    /** Delete a draft proforma invoice */
    public function destroy(ProformaInvoice $proformaInvoice): Response
    {
        Gate::authorize('update', $proformaInvoice);
        $this->mustBe($proformaInvoice, ['draft'], 'Only a draft proforma invoice can be deleted. Cancel it instead.');
        $proformaInvoice->delete();

        return response()->noContent();
    }

    /** Issue a draft: it takes the bank account for its currency and is fixed from then on */
    public function issue(ProformaInvoice $proformaInvoice): ProformaInvoiceResource
    {
        Gate::authorize('update', $proformaInvoice);
        $this->mustBe($proformaInvoice, ['draft'], 'Only a draft proforma invoice can be issued.');
        $proformaInvoice->load('currency', 'order');

        if (! in_array($proformaInvoice->order->status, ['confirmed', 'in_progress'], true)) {
            throw ValidationException::withMessages(['status' => 'The order is not confirmed.']);
        }

        if ($proformaInvoice->valid_until->lt(today())) {
            throw ValidationException::withMessages(['valid_until' => 'The validity date has passed. Set a later date first.']);
        }

        $proformaInvoice->update(['status' => 'issued', 'issued_at' => now(), 'bank' => OrderDocuments::bankFor($proformaInvoice->currency->code)]);

        return new ProformaInvoiceResource($proformaInvoice->load([...self::WITH, 'lines']));
    }

    /** Cancel a draft or issued proforma invoice (a new one can then be made) */
    public function cancel(ProformaInvoice $proformaInvoice): ProformaInvoiceResource
    {
        Gate::authorize('update', $proformaInvoice);
        $this->mustBe($proformaInvoice, ['draft', 'issued'], 'This proforma invoice is already cancelled.');
        $proformaInvoice->update(['status' => 'cancelled']);

        return new ProformaInvoiceResource($proformaInvoice->load([...self::WITH, 'lines']));
    }

    /** The data of the printable document: company, the bank account it was issued with, buyer, lines and totals (never the cost) */
    public function document(ProformaInvoice $proformaInvoice): JsonResponse
    {
        Gate::authorize('view', $proformaInvoice);
        $proformaInvoice->load(['currency', 'paymentTerm', 'lines.item', 'lines.unit', 'order.buyer.country', 'order.buyer.contacts', 'order.factory', 'order.shippingTerm', 'order.port']);
        $order = $proformaInvoice->order;
        $contact = $order->buyer->contacts->firstWhere('is_primary', true);

        return response()->json(['data' => OrderDocuments::letterhead() + [
            'bank' => $proformaInvoice->bank ?? OrderDocuments::bankFor($proformaInvoice->currency->code),
            'doc' => [
                'title' => 'Proforma invoice', 'label' => $proformaInvoice->code, 'status' => $proformaInvoice->status, 'date' => $proformaInvoice->pi_date->toDateString(),
                'valid_until' => $proformaInvoice->valid_until->toDateString(), 'reference' => $order->buyer_po_ref ? "Your order {$order->buyer_po_ref}" : "Order {$order->code}",
                'currency' => $proformaInvoice->currency->code, 'decimals' => $proformaInvoice->currency->decimals ?? 2, 'terms' => $proformaInvoice->terms,
                'payment_term' => $proformaInvoice->paymentTerm?->name, 'shipping_term' => $order->shippingTerm?->name, 'port' => $order->port?->name, 'delivery_note' => $order->delivery_note,
                'subtotal' => $proformaInvoice->subtotal, 'discount_amount' => $proformaInvoice->discount_amount, 'tax_percent' => $proformaInvoice->tax_percent,
                'tax_amount' => $proformaInvoice->tax_amount, 'total' => $proformaInvoice->total,
            ],
            'party' => ['role' => 'Bill to', 'name' => $order->buyer->name, 'address' => $order->factory->address ?? $order->buyer->address, 'country' => $order->buyer->country?->name, 'attention' => $contact?->name],
            'lines' => $proformaInvoice->lines->map(fn ($l) => ['no' => $l->sort, 'code' => $l->item?->code, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit?->code,
                'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent, 'line_total' => $l->line_total])->values(),
        ]]);
    }

    /** @param list<string> $statuses */
    private function mustBe(ProformaInvoice $pi, array $statuses, string $message): void
    {
        if (! in_array($pi->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
