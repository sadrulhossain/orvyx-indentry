<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LcAmendmentRequest;
use App\Http\Requests\Api\V1\LcStatusRequest;
use App\Http\Requests\Api\V1\LetterOfCreditRequest;
use App\Http\Resources\Api\V1\LetterOfCreditResource;
use App\Models\LetterOfCredit;
use App\Models\Order;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LetterOfCreditController extends Controller
{
    private const WITH = ['order.buyer', 'currency', 'amendments'];

    /**
     * List letters of credit
     *
     * `?search=` (LC number, issuing bank), `?sort=`, `?status=`, `?order_id=`, `?expiring=1` (open and expiring within 14 days), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', LetterOfCredit::class);

        return LetterOfCreditResource::collection(ListQuery::apply(
            LetterOfCredit::query()->with(self::WITH),
            $request,
            search: ['lc_number', 'issuing_bank'],
            sortable: ['lc_number', 'status', 'amount', 'issue_date', 'expiry_date', 'latest_shipment_date', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'order_id' => fn (Builder $q, string $v) => $q->where('order_id', (int) $v),
                'expiring' => fn (Builder $q, string $v) => $v === '1' ? $q->whereNotIn('status', ['expired', 'closed'])->whereDate('expiry_date', '<=', today()->addDays(14)) : $q,
            ],
            default: 'expiry_date',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a letter of credit with its amendments */
    public function show(LetterOfCredit $letterOfCredit): LetterOfCreditResource
    {
        Gate::authorize('view', $letterOfCredit);

        return new LetterOfCreditResource($letterOfCredit->load(self::WITH));
    }

    /** Record the buyer's letter of credit against an order (it starts as "received") */
    public function store(LetterOfCreditRequest $request, Order $order): LetterOfCreditResource
    {
        Gate::authorize('view', $order);
        $lc = $order->lettersOfCredit()->create($request->validated() + ['status' => 'received']);

        return new LetterOfCreditResource($lc->load(self::WITH));
    }

    /** Correct a letter of credit that has not been accepted yet */
    public function update(LetterOfCreditRequest $request, LetterOfCredit $letterOfCredit): LetterOfCreditResource
    {
        $letterOfCredit->update($request->validated());

        return new LetterOfCreditResource($letterOfCredit->load(self::WITH));
    }

    /** Delete a letter of credit that has not been accepted yet */
    public function destroy(LetterOfCredit $letterOfCredit): Response
    {
        Gate::authorize('update', $letterOfCredit);

        if ($letterOfCredit->status !== 'received') {
            throw ValidationException::withMessages(['status' => 'Only a letter of credit that has not been accepted yet can be deleted. Close it instead.']);
        }

        $letterOfCredit->delete();

        return response()->noContent();
    }

    /** Mark a letter of credit accepted by its bank, amendment requested, or closed */
    public function status(LcStatusRequest $request, LetterOfCredit $letterOfCredit): LetterOfCreditResource
    {
        $letterOfCredit->update(['status' => $request->validated('status')]);

        return new LetterOfCreditResource($letterOfCredit->load(self::WITH));
    }

    /** Record an amendment: it gets the next number and its new amount or dates replace the current ones (the letter of credit becomes "amended") */
    public function amend(LcAmendmentRequest $request, LetterOfCredit $letterOfCredit): LetterOfCreditResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($letterOfCredit, $data): void {
            $letterOfCredit->amendments()->create($data + ['amended_on' => today()->toDateString(), 'amendment_no' => (int) $letterOfCredit->amendments()->max('amendment_no') + 1]);
            $letterOfCredit->update(array_filter([
                'amount' => $data['new_amount'] ?? null, 'expiry_date' => $data['new_expiry_date'] ?? null, 'latest_shipment_date' => $data['new_latest_shipment_date'] ?? null,
            ], fn ($v) => $v !== null) + ['status' => 'amended']);
        });

        return new LetterOfCreditResource($letterOfCredit->load(self::WITH));
    }
}
