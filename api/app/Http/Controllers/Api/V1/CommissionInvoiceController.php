<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CommissionInvoiceRequest;
use App\Http\Resources\Api\V1\CommissionInvoiceResource;
use App\Models\CommissionInvoice;
use App\Services\CommissionBilling;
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

class CommissionInvoiceController extends Controller
{
    private const WITH = ['principal', 'currency'];

    private const FULL = ['principal', 'currency', 'receipts', 'commissions.shipment', 'commissions.order'];

    /**
     * List commission invoices
     *
     * `?search=` (code), `?sort=`, `?status=draft|issued|cancelled`, `?payment=unpaid|partial|paid`, `?overdue=1`, `?principal_id=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CommissionInvoice::class);

        return CommissionInvoiceResource::collection(ListQuery::apply(
            CommissionInvoice::query()->with(self::WITH),
            $request,
            search: ['code'],
            sortable: ['code', 'invoice_date', 'due_date', 'total', 'status', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'principal_id' => fn (Builder $q, string $v) => $q->where('principal_id', (int) $v),
                'payment' => fn (Builder $q, string $v) => match ($v) {
                    'paid' => $q->where('status', 'issued')->whereColumn('paid_amount', '>=', 'total'),
                    'partial' => $q->where('status', 'issued')->where('paid_amount', '>', 0)->whereColumn('paid_amount', '<', 'total'),
                    'unpaid' => $q->where('status', 'issued')->where('paid_amount', 0),
                    default => $q,
                },
                'overdue' => fn (Builder $q, string $v) => $v === '1' ? $q->where('status', 'issued')->whereColumn('paid_amount', '<', 'total')->whereDate('due_date', '<', today()) : $q,
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a commission invoice with its lines (the commission it bills) and its receipts */
    public function show(CommissionInvoice $commissionInvoice): CommissionInvoiceResource
    {
        Gate::authorize('view', $commissionInvoice);

        return new CommissionInvoiceResource($commissionInvoice->load(self::FULL));
    }

    /**
     * Create a draft commission invoice
     *
     * Takes the principal's accrued commission in the currency that is on no invoice yet: all of it, or only `commission_ids`. Fails when there is none.
     * Due date defaults to the invoice date plus `commissions.due_days`.
     */
    public function store(CommissionInvoiceRequest $request, NumberSeriesService $numbers): JsonResponse
    {
        $data = $request->validated();
        $invoice = null;

        DB::transaction(function () use ($data, $numbers, &$invoice): void {
            $commissions = CommissionBilling::billable((int) $data['principal_id'], (int) $data['currency_id'])
                ->when($data['commission_ids'] ?? null, fn (Builder $q, array $ids) => $q->whereKey($ids))->lockForUpdate()->get();

            if ($commissions->isEmpty() || (isset($data['commission_ids']) && $commissions->count() !== count($data['commission_ids']))) {
                throw ValidationException::withMessages(['commission_ids' => 'There is no open commission to bill for these choices.']);
            }

            $date = $data['invoice_date'] ?? today()->toDateString();
            $invoice = CommissionInvoice::query()->create([
                'code' => $numbers->issue('commission_invoice'), 'status' => 'draft', 'total' => 0, 'paid_amount' => 0, 'principal_id' => $data['principal_id'], 'currency_id' => $data['currency_id'], 'invoice_date' => $date,
                'due_date' => $data['due_date'] ?? now()->parse($date)->addDays((int) config('commissions.due_days'))->toDateString(), 'notes' => $data['notes'] ?? null,
            ]);
            CommissionBilling::fill($invoice, $commissions);
        });

        return (new CommissionInvoiceResource($invoice->load(self::FULL)))->response()->setStatusCode(201);
    }

    /** Change the dates and notes of a draft */
    public function update(CommissionInvoiceRequest $request, CommissionInvoice $commissionInvoice): CommissionInvoiceResource
    {
        $this->mustBe($commissionInvoice, ['draft'], 'Only a draft commission invoice can be edited.');
        $commissionInvoice->update($request->validated());

        return new CommissionInvoiceResource($commissionInvoice->load(self::FULL));
    }

    /** Delete a draft; its commission can be billed again */
    public function destroy(CommissionInvoice $commissionInvoice): Response
    {
        Gate::authorize('delete', $commissionInvoice);
        $this->mustBe($commissionInvoice, ['draft'], 'Only a draft commission invoice can be deleted.');

        DB::transaction(function () use ($commissionInvoice): void {
            CommissionBilling::release($commissionInvoice);
            $commissionInvoice->delete();
        });

        return response()->noContent();
    }

    /** Issue a draft: it takes the bank account for its currency and is fixed from then on */
    public function issue(CommissionInvoice $commissionInvoice): CommissionInvoiceResource
    {
        Gate::authorize('issue', $commissionInvoice);
        $this->mustBe($commissionInvoice, ['draft'], 'Only a draft commission invoice can be issued.');
        $commissionInvoice->load('currency');
        $commissionInvoice->update(['status' => 'issued', 'issued_at' => now(), 'bank' => OrderDocuments::bankFor($commissionInvoice->currency->code)]);

        return new CommissionInvoiceResource($commissionInvoice->load(self::FULL));
    }

    /** Cancel a draft or an issued invoice with no money received (void its receipts first); its commission can be billed again */
    public function cancel(CommissionInvoice $commissionInvoice): CommissionInvoiceResource
    {
        Gate::authorize('issue', $commissionInvoice);
        $this->mustBe($commissionInvoice, ['draft', 'issued'], 'This commission invoice is already cancelled.');

        if ($commissionInvoice->receipts()->where('status', 'recorded')->exists()) {
            throw ValidationException::withMessages(['status' => 'Money has been received on this invoice. Void its receipts first.']);
        }

        DB::transaction(function () use ($commissionInvoice): void {
            CommissionBilling::release($commissionInvoice);
            $commissionInvoice->update(['status' => 'cancelled']);
        });

        return new CommissionInvoiceResource($commissionInvoice->load(self::FULL));
    }

    /** The data of the printable invoice: company, the bank account it was issued with, the principal and the commission billed (no sales shares) */
    public function document(CommissionInvoice $commissionInvoice): JsonResponse
    {
        Gate::authorize('view', $commissionInvoice);
        $commissionInvoice->load(['principal.country', 'currency', 'commissions.shipment', 'commissions.order']);
        $principal = $commissionInvoice->principal;

        return response()->json(['data' => OrderDocuments::letterhead() + [
            'bank' => $commissionInvoice->bank ?? OrderDocuments::bankFor($commissionInvoice->currency->code),
            'doc' => [
                'title' => 'Commission invoice', 'label' => $commissionInvoice->code, 'status' => $commissionInvoice->status, 'date' => $commissionInvoice->invoice_date->toDateString(),
                'due_date' => $commissionInvoice->due_date?->toDateString(), 'currency' => $commissionInvoice->currency->code, 'decimals' => $commissionInvoice->currency->decimals ?? 2,
                'total' => $commissionInvoice->total, 'paid_amount' => $commissionInvoice->paid_amount, 'outstanding' => $commissionInvoice->outstanding()->toScale(2)->toString(),
                'notes' => $commissionInvoice->notes,
            ],
            'party' => ['role' => 'Bill to', 'name' => $principal->name, 'address' => $principal->address ?? null, 'country' => $principal->country?->name],
            'lines' => $commissionInvoice->commissions->values()->map(fn ($c, $i) => [
                'no' => $i + 1, 'description' => "Commission on shipment {$c->shipment?->code} (order {$c->order?->code})", 'base_amount' => $c->base_amount,
                'rate_percent' => $c->rate_percent, 'line_total' => $c->amount,
            ]),
        ]]);
    }

    /** @param list<string> $statuses */
    private function mustBe(CommissionInvoice $invoice, array $statuses, string $message): void
    {
        if (! in_array($invoice->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
