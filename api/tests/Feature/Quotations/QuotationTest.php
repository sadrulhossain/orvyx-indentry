<?php

use App\Models\Buyer;
use App\Models\Currency;
use App\Models\Item;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\NumberSeries;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Services\CurrencyConverter;
use App\Services\QuotationCalculator;
use App\Services\QuotationPricing;
use App\Support\Settings;
use Database\Seeders\QuotationsModuleSeeder;

const Q_ALL = ['quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete', 'quotations.send', 'quotations.view_cost'];
const Q_NO_COST = ['quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete', 'quotations.send'];

beforeEach(fn () => $this->seed(QuotationsModuleSeeder::class));

function usd(): int
{
    return Currency::where('code', 'USD')->value('id');
}

function itemId(string $code): int
{
    return Item::where('code', $code)->value('id');
}

/** A draft quotation made through the API, with two priced lines. */
function aQuotation(object $test, array $over = []): array
{
    return $test->postJson('/api/v1/quotations', $over + [
        'buyer_id' => Buyer::first()->id, 'currency_id' => usd(), 'discount_amount' => 41, 'tax_percent' => 5,
        'lines' => [
            ['item_id' => itemId('I-CH-001'), 'description' => 'Sample wetting agent', 'qty' => 500, 'unit_price' => 3.2, 'cost_price' => 2.8, 'cost_currency_id' => usd()],
            ['item_id' => itemId('I-CH-002'), 'description' => 'Demo softener', 'qty' => 200, 'unit_price' => 3.9, 'discount_percent' => 5],
        ],
    ])->assertCreated()->json('data');
}

function quoteUrls(): array
{
    $q = Quotation::first();

    return [
        ['get', '/api/v1/quotations'], ['post', '/api/v1/quotations'], ['get', '/api/v1/quotations/export'], ['get', '/api/v1/quotations/suggest'],
        ['get', "/api/v1/quotations/{$q->id}"], ['patch', "/api/v1/quotations/{$q->id}"], ['delete', "/api/v1/quotations/{$q->id}"], ['get', "/api/v1/quotations/{$q->id}/document"],
        ['post', "/api/v1/quotations/{$q->id}/send"], ['post', "/api/v1/quotations/{$q->id}/revise"], ['post', "/api/v1/quotations/{$q->id}/decision"],
        ['post', "/api/v1/quotations/{$q->id}/cancel"], ['post', '/api/v1/leads/'.Lead::query()->value('id').'/quotation'],
    ];
}

it('does its arithmetic in exact decimals and rounds to the currency', function () {
    $r = QuotationCalculator::totals([['qty' => 3, 'unit_price' => '19.995']], 2, 10, 10);
    expect($r['lines'])->toBe(['59.99'])->and($r['subtotal'])->toBe('59.99')->and($r['discount_amount'])->toBe('10.00')->and($r['tax_amount'])->toBe('5.00')->and($r['total'])->toBe('54.99');

    expect(QuotationCalculator::lineTotal(3, '33.5', 0, 0)->toString())->toBe('101')                 // half up, no decimals (yen)
        ->and(QuotationCalculator::lineTotal(1, '100', '10', 2)->toString())->toBe('90.00')
        ->and(QuotationCalculator::lineTotal('0.1', '0.2', 0, 4)->toString())->toBe('0.0200')          // no float drift
        ->and(QuotationCalculator::totals([['qty' => 1, 'unit_price' => 50]], 2, 999)['total'])->toBe('0.00') // a discount never goes below zero
        ->and(QuotationCalculator::marginPercent('3.4', '2.8'))->toBe('17.6')
        ->and(QuotationCalculator::marginPercent('0', '1'))->toBeNull()->and(QuotationCalculator::marginPercent('5', null))->toBeNull();
});

it('converts through a direct rate, its inverse or a common currency, and says so when it cannot', function () {
    $eur = Currency::where('code', 'EUR')->value('id');
    $bdt = Currency::where('code', 'BDT')->value('id');
    $today = now()->toDateString();

    expect(CurrencyConverter::convert('100', usd(), $bdt, $today, 2))->toBe('12000.00')                  // direct
        ->and(CurrencyConverter::convert('12000', $bdt, usd(), $today, 2))->toBe('100.00')             // inverse
        ->and(CurrencyConverter::convert('100', $eur, usd(), $today, 4))->toBe('108.3333')             // via BDT
        ->and(CurrencyConverter::convert('5', usd(), usd(), $today))->toBe('5.0000')
        ->and(CurrencyConverter::convert('5', usd(), $bdt, '2000-01-01'))->toBeNull()                  // no rate that early
        ->and(CurrencyConverter::convert('5', usd(), Currency::where('code', 'CHF')->value('id') ?? 99999, $today))->toBeNull();
});

it('suggests the price from the right tier of the active sales list and the cost from the purchase list', function () {
    $item = Item::where('code', 'I-CH-001')->first();
    $today = now()->toDateString();

    $small = QuotationPricing::suggest($item, '10', usd(), $today);
    $big = QuotationPricing::suggest($item, '1000', usd(), $today);

    expect($small['unit_price'])->toBe('3.4000')->and($big['unit_price'])->toBe('3.1000')
        ->and($small['cost_price'])->toBe('2.8000')->and($big['cost_price'])->toBe('2.5000')->and($small['cost_currency_id'])->toBe(usd())
        ->and($small['lead_time_days'])->toBe(21)
        ->and(QuotationPricing::suggest($item, '10', Currency::where('code', 'EUR')->value('id'), $today)['unit_price'])->toBeNull()   // no EUR sales list
        ->and(QuotationPricing::suggest($item, '10', usd(), '2000-01-01')['unit_price'])->toBeNull();                                  // outside the dates
});

it('answers 401 anonymously and 403 without permission on every quotation route', function () {
    foreach (quoteUrls() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (quoteUrls() as [$method, $url]) {
        $this->json($method, $url, ['buyer_id' => '', 'outcome' => 'x'])->assertForbidden();
    }
});

it('creates a draft with the next number, exact totals and a validity of thirty days', function () {
    actingAsRole('boss', Q_ALL);

    $q = aQuotation($this);

    expect($q['code'])->toStartWith('QT-')->and($q['revision'])->toBe(1)->and($q['status'])->toBe('draft')->and($q['editable'])->toBeTrue()
        ->and($q['subtotal'])->toBe('2341.00')->and($q['discount_amount'])->toBe('41.00')->and($q['tax_amount'])->toBe('115.00')->and($q['total'])->toBe('2415.00')
        ->and(array_column($q['lines'], 'line_total'))->toBe(['1600.00', '741.00'])->and(array_column($q['lines'], 'sort'))->toBe([1, 2])
        ->and($q['valid_until'])->toBe(today()->addDays(30)->toDateString())
        ->and(NumberSeries::where('doc_type', 'quotation')->value('next_number'))->toBe(5); // three samples plus this one
});

it('validates a quotation and its lines and names the fields', function () {
    actingAsRole('boss', Q_ALL);

    $response = $this->postJson('/api/v1/quotations', [
        'buyer_id' => 99999, 'currency_id' => 'x', 'valid_until' => '2020-01-01', 'quote_date' => '2026-01-01', 'tax_percent' => 150,
        'lines' => [['description' => '', 'qty' => 0, 'unit_price' => -1, 'item_id' => 99999]],
    ])->assertStatus(422);

    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['buyer_id', 'currency_id', 'valid_until', 'tax_percent',
        'lines.0.description', 'lines.0.qty', 'lines.0.unit_price', 'lines.0.item_id']);

    $other = Buyer::skip(1)->first();
    $factory = Buyer::first()->factories()->first();
    $this->postJson('/api/v1/quotations', ['buyer_id' => $other->id, 'currency_id' => usd(), 'buyer_factory_id' => $factory->id])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['buyer_factory_id']]]);
});

it('allows a free-text line and recomputes when the lines, discount or tax change', function () {
    actingAsRole('boss', Q_ALL);
    $q = aQuotation($this);
    $keep = $q['lines'][0];

    $res = $this->patchJson("/api/v1/quotations/{$q['id']}", ['discount_amount' => 0, 'tax_percent' => 0, 'lines' => [
        ['id' => $keep['id'], 'item_id' => $keep['item_id'], 'description' => 'Wetting agent', 'qty' => 10, 'unit_price' => 3],
        ['description' => 'Freight and handling (free text)', 'qty' => 1, 'unit_price' => 250.5],
    ]])->assertOk()->json('data');

    expect($res['total'])->toBe('280.50')->and(count($res['lines']))->toBe(2)->and($res['lines'][0]['id'])->toBe($keep['id'])->and($res['lines'][1]['item_id'])->toBeNull();

    $this->patchJson("/api/v1/quotations/{$q['id']}", ['lines' => [['id' => 99999, 'description' => 'x', 'qty' => 1, 'unit_price' => 1]]])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines.0.id']]]);
});

it('sends a draft, locks it, and moves its lead to quoted', function () {
    actingAsRole('boss', Q_ALL);
    $lead = Lead::where('code', 'LD-DEMO-1')->first();
    $q = aQuotation($this, ['lead_id' => $lead->id]);

    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.editable', false);
    expect($lead->fresh()->stage)->toBe('quoted');

    $this->patchJson("/api/v1/quotations/{$q['id']}", ['notes' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->deleteJson("/api/v1/quotations/{$q['id']}")->assertStatus(422);
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertStatus(422);
});

it('refuses to send an empty quotation or one whose validity has ended', function () {
    actingAsRole('boss', Q_ALL);
    $empty = $this->postJson('/api/v1/quotations', ['buyer_id' => Buyer::first()->id, 'currency_id' => usd()])->assertCreated()->json('data');
    $this->postJson("/api/v1/quotations/{$empty['id']}/send")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines']]]);

    $old = aQuotation($this);
    Quotation::whereKey($old['id'])->update(['valid_until' => today()->subDay()->toDateString()]);
    $this->postJson("/api/v1/quotations/{$old['id']}/send")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['valid_until']]]);
});

it('revises a sent quotation into a draft with the next revision and the same code', function () {
    actingAsRole('boss', Q_ALL);
    $q = aQuotation($this);
    $this->postJson("/api/v1/quotations/{$q['id']}/revise")->assertStatus(422); // a draft is edited, not revised
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk();

    $rev = $this->postJson("/api/v1/quotations/{$q['id']}/revise")->assertCreated()->json('data');

    expect($rev['code'])->toBe($q['code'])->and($rev['revision'])->toBe(2)->and($rev['label'])->toBe("{$q['code']} rev 2")->and($rev['status'])->toBe('draft')
        ->and($rev['parent_id'])->toBe($q['id'])->and($rev['total'])->toBe('2415.00')->and(count($rev['lines']))->toBe(2)->and($rev['sent_at'])->toBeNull()
        ->and(Quotation::find($q['id'])->is_current)->toBeFalse();

    $this->postJson("/api/v1/quotations/{$q['id']}/revise")->assertStatus(422); // the old one is no longer current
    $this->getJson('/api/v1/quotations?current=1&search='.$q['code'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.revision', 2);

    $this->deleteJson("/api/v1/quotations/{$rev['id']}")->assertNoContent();   // dropping the draft revision gives the place back
    expect(Quotation::find($q['id'])->is_current)->toBeTrue();
});

it('records the answer, closes the lead on acceptance and refuses a second answer', function () {
    actingAsRole('boss', Q_ALL);
    $lead = Lead::where('code', 'LD-DEMO-2')->first();
    $q = aQuotation($this, ['lead_id' => $lead->id]);

    $this->postJson("/api/v1/quotations/{$q['id']}/decision", ['outcome' => 'accepted'])->assertStatus(422); // not sent yet
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk();
    $this->postJson("/api/v1/quotations/{$q['id']}/decision", ['outcome' => 'maybe'])->assertStatus(422);
    $this->postJson("/api/v1/quotations/{$q['id']}/decision", ['outcome' => 'accepted'])->assertOk()->assertJsonPath('data.status', 'accepted');

    expect($lead->fresh()->stage)->toBe('won');
    $this->postJson("/api/v1/quotations/{$q['id']}/decision", ['outcome' => 'rejected'])->assertStatus(422);
    $this->postJson("/api/v1/quotations/{$q['id']}/cancel")->assertStatus(422);
});

it('cancels a draft or a sent quotation', function () {
    actingAsRole('boss', Q_ALL);
    $q = aQuotation($this);

    $this->postJson("/api/v1/quotations/{$q['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->patchJson("/api/v1/quotations/{$q['id']}", ['notes' => 'x'])->assertStatus(422);
});

it('marks sent quotations past their validity as expired, and they can then be revised', function () {
    actingAsRole('boss', Q_ALL);
    $sent = Quotation::where('delivery_note', 'Sample quotation 2 (sent)')->first();
    $sent->update(['valid_until' => today()->subDay()->toDateString()]);

    $this->artisan('quotations:expire')->assertSuccessful();

    expect($sent->fresh()->status)->toBe('expired')->and(Quotation::where('delivery_note', 'Sample quotation 1 (draft)')->value('status'))->toBe('draft');
    $this->postJson("/api/v1/quotations/{$sent->id}/revise")->assertCreated();
});

it('shows and accepts the internal cost only with quotations.view_cost, and never wipes it for others', function () {
    actingAsRole('boss', Q_ALL);
    $q = aQuotation($this);

    expect($q['lines'][0])->toHaveKey('cost_price')->and($q['lines'][0]['margin_percent'])->toBe('12.5')->and($q)->toHaveKey('margin_percent')->and($q['margin_percent'])->toBeNull(); // line 2 has no cost

    actingAsRole('seller', Q_NO_COST);
    $view = $this->getJson("/api/v1/quotations/{$q['id']}")->assertOk()->json('data');
    expect($view['lines'][0])->not->toHaveKey('cost_price')->and($view['lines'][0])->not->toHaveKey('margin_percent')->and($view)->not->toHaveKey('margin_percent');

    $this->patchJson("/api/v1/quotations/{$q['id']}", ['lines' => [['id' => $view['lines'][0]['id'], 'description' => 'Edited', 'qty' => 500, 'unit_price' => 3.3, 'cost_price' => 0.01, 'cost_currency_id' => usd()]]])->assertOk();
    expect(QuotationLine::find($view['lines'][0]['id'])->cost_price)->toBe('2.8000'); // untouched

    $this->getJson('/api/v1/quotations/suggest?item_id='.itemId('I-CH-001').'&currency_id='.usd().'&qty=10')->assertOk()->assertJsonPath('data.unit_price', '3.4000')->assertJsonPath('data.cost_price', null);
});

it('suggests a price over the API for those who may write quotations', function () {
    actingAsRole('boss', Q_ALL);

    $this->getJson('/api/v1/quotations/suggest?item_id='.itemId('I-CH-001').'&currency_id='.usd().'&qty=1000')->assertOk()
        ->assertJsonPath('data.unit_price', '3.1000')->assertJsonPath('data.cost_price', '2.5000');
    $this->getJson('/api/v1/quotations/suggest?item_id=99999&currency_id='.usd())->assertStatus(422);

    actingAsRole('viewer', ['quotations.view']);
    $this->getJson('/api/v1/quotations/suggest?item_id='.itemId('I-CH-001').'&currency_id='.usd())->assertForbidden();
});

it('builds a quotation from a lead with its buyer, items and prices', function () {
    actingAsRole('boss', [...Q_ALL, 'leads.view']);
    $lead = Lead::where('code', 'LD-DEMO-2')->first();

    $this->postJson("/api/v1/leads/{$lead->id}/quotation")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['buyer_id']]]); // no buyer yet
    $lead->update(['buyer_id' => Buyer::first()->id]);

    $q = $this->postJson("/api/v1/leads/{$lead->id}/quotation")->assertCreated()->json('data');

    expect($q['lead_id'])->toBe($lead->id)->and($q['buyer_id'])->toBe(Buyer::first()->id)->and($q['sales_person_id'])->toBe($lead->sales_person_id)->and($q['currency_id'])->toBe(usd())
        ->and($q['lines'][0]['qty'])->toBe('500.000')->and($q['lines'][0]['unit_price'])->toBe('3.4000') // 500 kg is below the 1000 kg tier
        ->and($q['lines'][0]['cost_price'])->not->toBeNull();
});

it('serves the printable document without the cost, with the bank account of the currency', function () {
    actingAsRole('boss', Q_ALL);
    Settings::set(['bank_accounts' => [
        ['bank' => 'Sample Bank', 'account_name' => 'My Company', 'account_number' => '111', 'currency' => 'EUR'],
        ['bank' => 'Demo Bank', 'account_name' => 'My Company', 'account_number' => '222', 'currency' => 'USD'],
    ], 'doc_footer' => 'Thank you for your enquiry.']);
    $q = aQuotation($this);

    $doc = $this->getJson("/api/v1/quotations/{$q['id']}/document")->assertOk()->json('data');

    expect($doc['bank']['account_number'])->toBe('222')->and($doc['footer'])->toBe('Thank you for your enquiry.')->and($doc['company']['name'])->not->toBeEmpty()
        ->and($doc['quotation']['label'])->toBe($q['label'])->and($doc['quotation']['total'])->toBe('2415.00')->and($doc['lines'])->toHaveCount(2)
        ->and(json_encode($doc))->not->toContain('cost');

    $this->get('/api/v1/quotations/export')->assertOk();
});

it('lists, filters and sorts quotations', function () {
    actingAsRole('boss', Q_ALL);

    $this->getJson('/api/v1/quotations')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/quotations?status=sent')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.delivery_note', 'Sample quotation 2 (sent)');
    $this->getJson('/api/v1/quotations?expiring=1')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/quotations?sort=-total&per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/quotations?sort=notes')->assertStatus(422);
});

it('seeds the samples idempotently with their menu', function () {
    $before = [Quotation::count(), QuotationLine::count()];

    $this->seed(QuotationsModuleSeeder::class);

    expect([Quotation::count(), QuotationLine::count()])->toBe($before)->and($before)->toBe([3, 5])->and(Menu::where('path', '/quotations')->count())->toBe(1);
});

it('lets the licence switch quotations off', function () {
    actingAsRole('boss', Q_ALL);
    config(['licence.disabled' => ['quotations']]);

    $this->getJson('/api/v1/quotations')->assertNotFound();
});
