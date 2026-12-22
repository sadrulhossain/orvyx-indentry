<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MoneyReceiptRequest;
use App\Http\Resources\Api\V1\MoneyReceiptResource;
use App\Models\CommissionInvoice;
use App\Models\MoneyReceipt;
use App\Services\CommissionBilling;
use App\Services\NumberSeriesService;
use App\Support\ListQuery;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MoneyReceiptController extends Controller
{
    private const WITH = ['invoice.currency', 'invoice.principal'];

    /**
     * List money receipts
     *
     * `?search=` (code, reference), `?sort=`, `?status=recorded|void`, `?commission_invoice_id=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MoneyReceipt::class);

        return MoneyReceiptResource::collection(ListQuery::apply(
            MoneyReceipt::query()->with(self::WITH),
            $request,
            search: ['code', 'reference'],
            sortable: ['code', 'received_on', 'amount', 'status', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'commission_invoice_id' => fn (Builder $q, string $v) => $q->where('commission_invoice_id', (int) $v),
            ],
            default: '-received_on',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Record money received against an issued commission invoice; it cannot be more than what is outstanding */
    public function store(MoneyReceiptRequest $request, CommissionInvoice $commissionInvoice, NumberSeriesService $numbers): JsonResponse
    {
        $data = $request->validated();
        $receipt = null;

        DB::transaction(function () use ($data, $commissionInvoice, $numbers, &$receipt): void {
            $invoice = CommissionInvoice::query()->lockForUpdate()->findOrFail($commissionInvoice->id);
            CommissionBilling::mustBeIssued($invoice);

            if (BigDecimal::of((string) $data['amount'])->isGreaterThan($invoice->outstanding())) {
                throw ValidationException::withMessages(['amount' => "The amount is more than the {$invoice->outstanding()->toScale(2)} outstanding."]);
            }

            $receipt = $invoice->receipts()->create($data + ['code' => $numbers->issue('money_receipt'), 'received_on' => today()->toDateString(), 'status' => 'recorded']);
            CommissionBilling::syncPaid($invoice);
        });

        return (new MoneyReceiptResource($receipt->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Void a mistaken receipt: the invoice shows the money as not received (a share already paid out may then exceed what is earned) */
    public function void(MoneyReceipt $moneyReceipt): MoneyReceiptResource
    {
        Gate::authorize('void', $moneyReceipt);

        if ($moneyReceipt->status !== 'recorded') {
            throw ValidationException::withMessages(['status' => 'This receipt is already void.']);
        }

        DB::transaction(function () use ($moneyReceipt): void {
            $moneyReceipt->update(['status' => 'void']);
            CommissionBilling::syncPaid($moneyReceipt->invoice);
        });

        return new MoneyReceiptResource($moneyReceipt->load(self::WITH));
    }
}
