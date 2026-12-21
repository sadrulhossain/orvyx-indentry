<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\QuotationDecisionRequest;
use App\Http\Requests\Api\V1\QuotationRequest;
use App\Http\Requests\Api\V1\QuotationSuggestRequest;
use App\Http\Resources\Api\V1\QuotationResource;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Item;
use App\Models\Lead;
use App\Models\Quotation;
use App\Services\ApprovalService;
use App\Services\NumberSeriesService;
use App\Services\QuotationCalculator;
use App\Services\QuotationPricing;
use App\Support\Csv;
use App\Support\Licence;
use App\Support\ListQuery;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuotationController extends Controller
{
    private const WITH = ['buyer', 'principal', 'lead', 'salesPerson', 'currency'];

    /**
     * List quotations
     *
     * `?search=` (code), `?sort=`, `?status=`, `?buyer_id=`, `?sales_person_id=`, `?lead_id=`, `?current=1` (newest revisions only),
     * `?expiring=1` (sent and valid for 7 more days at most), `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Quotation::class);

        return QuotationResource::collection($this->query($request)->paginate(ListQuery::perPage($request)));
    }

    /** Show a quotation with its lines */
    public function show(Quotation $quotation): QuotationResource
    {
        Gate::authorize('view', $quotation);

        return new QuotationResource($this->loaded($quotation));
    }

    /** Create a draft quotation (the code comes from the "quotation" series; valid for 30 days unless `valid_until` is given) */
    public function store(QuotationRequest $request, NumberSeriesService $numbers): QuotationResource
    {
        $data = $request->validated();
        $quotation = new Quotation;

        DB::transaction(function () use ($quotation, $data, $numbers): void {
            $today = today();
            $quotation->forceFill([
                'code' => $numbers->issue('quotation'), 'revision' => 1, 'is_current' => true, 'status' => 'draft',
                'quote_date' => $data['quote_date'] ?? $today->toDateString(),
                'valid_until' => $data['valid_until'] ?? $today->copy()->addDays(config('quotations.default_validity_days'))->toDateString(),
            ]);
            $this->persist($quotation, $data);
        });

        return new QuotationResource($this->loaded($quotation));
    }

    /** Update a draft quotation (sending `lines` replaces them) */
    public function update(QuotationRequest $request, Quotation $quotation): QuotationResource
    {
        DB::transaction(fn () => $this->persist($quotation, $request->validated()));

        return new QuotationResource($this->loaded($quotation));
    }

    /** Delete a draft quotation (a draft revision gives the current place back to the one it revised) */
    public function destroy(Quotation $quotation): Response
    {
        Gate::authorize('delete', $quotation);
        $this->mustBe($quotation, ['draft'], 'Only a draft quotation can be deleted. Cancel it instead.');

        DB::transaction(function () use ($quotation): void {
            $quotation->delete();
            $quotation->parent?->update(['is_current' => true]);
        });

        return response()->noContent();
    }

    /** Send a draft: it needs lines and a validity that has not ended, and it is locked from then on (a linked lead moves to "quoted") */
    public function send(Quotation $quotation): QuotationResource
    {
        Gate::authorize('send', $quotation);
        $this->mustBe($quotation, ['draft'], 'Only a draft quotation can be sent.');

        if (! $quotation->lines()->exists()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line before sending.']);
        }

        if ($quotation->valid_until->lt(today())) {
            throw ValidationException::withMessages(['valid_until' => 'The validity date has passed. Set a later date first.']);
        }

        if (Licence::enabled('approvals') && ! ApprovalService::clearToSend($quotation)) {
            $why = implode(', ', ApprovalService::reasons($quotation));

            throw ValidationException::withMessages(['approval' => "This quotation needs approval before it is sent ({$why}). Ask for approval first."]);
        }

        DB::transaction(function () use ($quotation): void {
            $quotation->update(['status' => 'sent', 'sent_at' => now()]);
            $lead = $quotation->lead;

            if ($lead !== null && in_array($lead->stage, ['new', 'contacted', 'qualified'], true)) {
                $lead->update(['stage' => 'quoted']);
            }
        });

        return new QuotationResource($this->loaded($quotation));
    }

    /** Revise a sent, rejected or expired quotation: a new draft with the same code and the next revision, copying the lines */
    public function revise(Quotation $quotation): JsonResponse
    {
        Gate::authorize('create', Quotation::class);
        $this->mustBe($quotation, config('quotations.revisable'), 'Only a sent, rejected or expired quotation can be revised.');

        if (! $quotation->is_current) {
            throw ValidationException::withMessages(['status' => 'A newer revision exists. Revise that one.']);
        }

        $copy = DB::transaction(function () use ($quotation): Quotation {
            $today = today();
            $copy = $quotation->replicate(['sent_at', 'decided_at'])->forceFill([
                'revision' => $quotation->revision + 1, 'parent_id' => $quotation->id, 'is_current' => true, 'status' => 'draft',
                'quote_date' => $today->toDateString(), 'valid_until' => $today->copy()->addDays(config('quotations.default_validity_days'))->toDateString(),
            ]);
            $copy->save();

            foreach ($quotation->lines as $line) {
                $copy->lines()->create($line->only(['sort', 'item_id', 'description', 'qty', 'unit_id', 'unit_price', 'discount_percent', 'line_total', 'lead_time_days', 'cost_price', 'cost_currency_id']));
            }

            $quotation->update(['is_current' => false]);

            return $copy;
        });

        return (new QuotationResource($this->loaded($copy)))->response()->setStatusCode(201);
    }

    /** Record the buyer's answer to a sent quotation (an accepted one closes its lead as won) */
    public function decide(QuotationDecisionRequest $request, Quotation $quotation): QuotationResource
    {
        $this->mustBe($quotation, ['sent'], 'Only a sent quotation can be accepted or rejected.');

        DB::transaction(function () use ($request, $quotation): void {
            $quotation->update(['status' => $request->validated('outcome'), 'decided_at' => now()]);
            $lead = $quotation->lead;

            if ($request->validated('outcome') === 'accepted' && $lead !== null && ! $lead->isClosed()) {
                $lead->update(['stage' => 'won']);
            }
        });

        return new QuotationResource($this->loaded($quotation));
    }

    /** Cancel a draft or sent quotation */
    public function cancel(Quotation $quotation): QuotationResource
    {
        Gate::authorize('update', $quotation);
        $this->mustBe($quotation, ['draft', 'sent'], 'Only a draft or sent quotation can be cancelled.');
        $quotation->update(['status' => 'cancelled', 'decided_at' => now()]);

        return new QuotationResource($this->loaded($quotation));
    }

    /**
     * Suggest a price
     *
     * The selling price from the current sales price list (right quantity tier, the quotation's currency) and, for users who may see costs,
     * the purchase cost from the principal's list. Nothing is invented: a value with no price list behind it is null.
     */
    public function suggest(QuotationSuggestRequest $request): JsonResponse
    {
        $data = $request->validated();
        $item = Item::query()->findOrFail($data['item_id']);
        $suggestion = QuotationPricing::suggest($item, (string) ($data['qty'] ?? 1), (int) $data['currency_id'], $data['date'] ?? today()->toDateString(), $data['principal_id'] ?? null);

        if (! $request->user()->can('viewCost', Quotation::class)) {
            $suggestion['cost_price'] = $suggestion['cost_currency_id'] = null;
        }

        return response()->json(['data' => $suggestion]);
    }

    /** Create a draft quotation from a lead: its buyer, sales person and the items it asks for, priced from the price lists */
    public function fromLead(Request $request, Lead $lead, NumberSeriesService $numbers): JsonResponse
    {
        Gate::authorize('view', $lead);
        Gate::authorize('create', Quotation::class);

        if ($lead->buyer_id === null) {
            throw ValidationException::withMessages(['buyer_id' => 'Convert the lead to a buyer first.']);
        }

        $currencyId = $lead->currency_id ?? Currency::query()->where('code', Settings::get('base_currency'))->value('id') ?? Currency::query()->orderBy('id')->value('id');

        if ($currencyId === null) {
            throw ValidationException::withMessages(['currency_id' => 'Set up a currency first.']);
        }

        $quotation = new Quotation;
        DB::transaction(function () use ($quotation, $lead, $currencyId, $numbers, $request): void {
            $today = today();
            $quotation->forceFill([
                'code' => $numbers->issue('quotation'), 'revision' => 1, 'is_current' => true, 'status' => 'draft', 'quote_date' => $today->toDateString(),
                'valid_until' => $today->copy()->addDays(config('quotations.default_validity_days'))->toDateString(),
            ]);
            $lines = [];

            foreach ($lead->items()->with('item')->get() as $row) {
                $qty = $row->qty ?? '1';
                $hint = QuotationPricing::suggest($row->item, (string) $qty, (int) $currencyId, $today->toDateString());
                $lines[] = ['item_id' => $row->item_id, 'description' => $row->item->name, 'qty' => $qty, 'unit_id' => $row->unit_id ?? $hint['unit_id'], 'unit_price' => $hint['unit_price'] ?? 0,
                    'lead_time_days' => $hint['lead_time_days'], 'cost_price' => $hint['cost_price'], 'cost_currency_id' => $hint['cost_currency_id']];
            }

            $this->persist($quotation, ['buyer_id' => $lead->buyer_id, 'lead_id' => $lead->id, 'sales_person_id' => $lead->sales_person_id, 'currency_id' => $currencyId, 'lines' => $lines], $request->user()->can('viewCost', Quotation::class));
        });

        return (new QuotationResource($this->loaded($quotation)))->response()->setStatusCode(201);
    }

    /** The data of the printable document: company, bank account for the currency, header and footer, buyer, lines and totals (never the cost) */
    public function document(Quotation $quotation): JsonResponse
    {
        Gate::authorize('view', $quotation);
        $quotation->load([...self::WITH, 'factory', 'paymentTerm', 'shippingTerm', 'buyer.country', 'buyer.contacts', 'lines.item', 'lines.unit']);
        $banks = (array) Settings::get('bank_accounts');
        $code = $quotation->currency->code;
        $bank = collect($banks)->firstWhere('currency', $code) ?? collect($banks)->first(fn ($b) => empty($b['currency'])) ?? null;
        $contact = $quotation->buyer->contacts->firstWhere('is_primary', true);

        return response()->json(['data' => [
            'company' => ['name' => Settings::get('company_name'), 'address' => Settings::get('address'), 'phone' => Settings::get('phone'), 'email' => Settings::get('email'), 'website' => Settings::get('website')],
            'header' => Settings::get('doc_header'),
            'footer' => Settings::get('doc_footer'),
            'bank' => $bank,
            'quotation' => [
                'label' => $quotation->label(), 'status' => $quotation->status, 'quote_date' => $quotation->quote_date->toDateString(), 'valid_until' => $quotation->valid_until->toDateString(),
                'currency' => $code, 'decimals' => $quotation->currency->decimals ?? 2, 'delivery_note' => $quotation->delivery_note, 'terms' => $quotation->terms,
                'payment_term' => $quotation->paymentTerm?->name, 'shipping_term' => $quotation->shippingTerm?->name, 'port' => $this->portLabel($quotation),
                'principal' => $quotation->principal?->name, 'sales_person' => $quotation->salesPerson?->name,
                'subtotal' => $quotation->subtotal, 'discount_amount' => $quotation->discount_amount, 'tax_percent' => $quotation->tax_percent, 'tax_amount' => $quotation->tax_amount, 'total' => $quotation->total,
            ],
            'buyer' => ['name' => $quotation->buyer->name, 'address' => $quotation->factory->address ?? $quotation->buyer->address, 'country' => $quotation->buyer->country?->name,
                'attention' => $contact?->name, 'factory' => $quotation->factory?->name],
            'lines' => $quotation->lines->map(fn ($l) => ['no' => $l->sort, 'code' => $l->item?->code, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit?->code,
                'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent, 'line_total' => $l->line_total, 'lead_time_days' => $l->lead_time_days])->values(),
        ]]);
    }

    /** Export quotations as CSV (same search and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Quotation::class);

        return Csv::download('quotations.csv', ['code', 'revision', 'buyer', 'status', 'quote_date', 'valid_until', 'currency', 'total', 'sales_person'], $this->query($request)->lazy()->map(
            fn (Quotation $q) => [$q->code, $q->revision, $q->buyer->name, $q->status, $q->quote_date->toDateString(), $q->valid_until->toDateString(), $q->currency->code, $q->total, $q->salesPerson?->name],
        ));
    }

    /** @return Builder<Quotation> */
    private function query(Request $request): Builder
    {
        return ListQuery::apply(
            Quotation::query()->with(self::WITH)->withCount('lines'),
            $request,
            search: ['code'],
            sortable: ['code', 'status', 'quote_date', 'valid_until', 'total', 'created_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'buyer_id' => fn (Builder $q, string $v) => $q->where('buyer_id', (int) $v),
                'sales_person_id' => fn (Builder $q, string $v) => $q->where('sales_person_id', (int) $v),
                'lead_id' => fn (Builder $q, string $v) => $q->where('lead_id', (int) $v),
                'current' => fn (Builder $q, string $v) => $v === '1' ? $q->where('is_current', true) : $q,
                'expiring' => fn (Builder $q, string $v) => $v === '1' ? $q->where('status', 'sent')->whereDate('valid_until', '<=', today()->addDays(7)) : $q,
            ],
            default: '-created_at',
        );
    }

    /**
     * Save the header, replace the lines when sent, and recompute every total.
     *
     * @param  array<string, mixed>  $data
     */
    private function persist(Quotation $quotation, array $data, ?bool $canCost = null): void
    {
        $lines = $data['lines'] ?? null;
        unset($data['lines']);
        $quotation->fill($data)->save();

        if ($lines !== null) {
            $this->syncLines($quotation, $lines, $canCost ?? (bool) request()->user()?->can('viewCost', Quotation::class));
        }

        $this->recalculate($quotation);
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function syncLines(Quotation $quotation, array $lines, bool $canCost): void
    {
        $existing = $quotation->lines()->get()->keyBy('id');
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
                $keep[] = $quotation->lines()->create($values + ['line_total' => 0])->id;
            }
        }

        $quotation->lines()->whereNotIn('id', $keep)->delete();
    }

    private function recalculate(Quotation $quotation): void
    {
        $decimals = $quotation->currency()->value('decimals') ?? 2;
        $lines = $quotation->lines()->get();
        $totals = QuotationCalculator::totals($lines->map(fn ($l) => ['qty' => $l->qty, 'unit_price' => $l->unit_price, 'discount_percent' => $l->discount_percent])->all(), (int) $decimals, $quotation->discount_amount ?? 0, $quotation->tax_percent ?? 0);

        foreach ($lines->values() as $i => $line) {
            $line->update(['line_total' => $totals['lines'][$i]]);
        }

        $quotation->update(['subtotal' => $totals['subtotal'], 'discount_amount' => $totals['discount_amount'], 'tax_amount' => $totals['tax_amount'], 'total' => $totals['total']]);
    }

    private function portLabel(Quotation $quotation): ?string
    {
        $port = $quotation->port;

        return $port === null ? null : trim($port->name.', '.(string) Country::query()->whereKey($port->getAttribute('country_id'))->value('name'), ', ');
    }

    /** @param list<string> $statuses */
    private function mustBe(Quotation $quotation, array $statuses, string $message): void
    {
        if (! in_array($quotation->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function loaded(Quotation $quotation): Quotation
    {
        $quotation->load([...self::WITH, 'lines.item', 'lines.unit'])->loadCount('lines');
        $quotation->lines->each(fn ($line) => $line->setRelation('quotation', $quotation));

        return $quotation;
    }
}
