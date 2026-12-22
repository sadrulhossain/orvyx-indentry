<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaymentVoucherRequest;
use App\Http\Resources\Api\V1\PaymentVoucherResource;
use App\Models\PaymentVoucher;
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

class PaymentVoucherController extends Controller
{
    private const WITH = ['salesPerson', 'currency'];

    /**
     * List payment vouchers
     *
     * `?search=` (code, reference), `?sort=`, `?status=recorded|void`, `?sales_person_id=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PaymentVoucher::class);

        return PaymentVoucherResource::collection(ListQuery::apply(
            PaymentVoucher::query()->with(self::WITH),
            $request,
            search: ['code', 'reference'],
            sortable: ['code', 'paid_on', 'amount', 'status', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
            ],
            default: '-paid_on',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Pay out a sales person's share; it cannot be more than what is earned (shares on fully paid invoices) less what has been paid out in that currency */
    public function store(PaymentVoucherRequest $request, NumberSeriesService $numbers): JsonResponse
    {
        $data = $request->validated();
        $voucher = null;

        DB::transaction(function () use ($data, $numbers, &$voucher): void {
            // Serialise payouts to one person so two vouchers cannot both use the same balance.
            DB::table('sales_persons')->where('id', $data['sales_person_id'])->lockForUpdate()->first();
            $payable = CommissionBilling::payable((int) $data['sales_person_id'], (int) $data['currency_id']);

            if (BigDecimal::of((string) $data['amount'])->isGreaterThan($payable)) {
                throw ValidationException::withMessages(['amount' => "The amount is more than the {$payable->toScale(2)} payable."]);
            }

            $voucher = PaymentVoucher::query()->create($data + ['code' => $numbers->issue('payment_voucher'), 'paid_on' => today()->toDateString(), 'status' => 'recorded']);
        });

        return (new PaymentVoucherResource($voucher->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Void a mistaken payout; the amount becomes payable again */
    public function void(PaymentVoucher $paymentVoucher): PaymentVoucherResource
    {
        Gate::authorize('void', $paymentVoucher);

        if ($paymentVoucher->status !== 'recorded') {
            throw ValidationException::withMessages(['status' => 'This voucher is already void.']);
        }

        $paymentVoucher->update(['status' => 'void']);

        return new PaymentVoucherResource($paymentVoucher->load(self::WITH));
    }
}
