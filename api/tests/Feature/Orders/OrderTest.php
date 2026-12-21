<?php

use App\Models\Buyer;
use App\Models\Currency;
use App\Models\Item;
use App\Models\LetterOfCredit;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\PaymentTerm;
use App\Models\Principal;
use App\Models\ProformaInvoice;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Support\Settings;
use Database\Seeders\OrdersModuleSeeder;

const ORD_ALL = [
    'quotations.view', 'quotations.create', 'quotations.update', 'quotations.send', 'quotations.view_cost',
    'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.confirm', 'orders.view_cost',
    'proforma_invoices.view', 'proforma_invoices.create', 'proforma_invoices.update',
    'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.update', 'purchase_orders.issue',
    'letters_of_credit.view', 'letters_of_credit.create', 'letters_of_credit.update',
];

beforeEach(fn () => $this->seed(OrdersModuleSeeder::class));

function ordCurrency(string $code): int
{
    return Currency::where('code', $code)->value('id');
}

function ordTerm(string $code): int
{
    return PaymentTerm::where('code', $code)->value('id');
}

/** A draft order keyed in by hand: one line, 100 x 10 USD with a cost of 5 USD (total 1000). */
function ordMake(object $test, array $over = []): array
{
    return $test->postJson('/api/v1/orders', $over + [
        'buyer_id' => Buyer::first()->id, 'currency_id' => ordCurrency('USD'), 'payment_term_id' => ordTerm('TT-ADV'),
        'lines' => [['item_id' => Item::where('code', 'I-CH-001')->value('id'), 'description' => 'Sample wetting agent', 'qty' => 100, 'unit_price' => 10, 'cost_price' => 5, 'cost_currency_id' => ordCurrency('USD')]],
    ])->assertCreated()->json('data');
}

function ordConfirmed(object $test, array $over = []): array
{
    $o = ordMake($test, $over);
    $test->postJson("/api/v1/orders/{$o['id']}/confirm")->assertOk();

    return $o;
}

function ordLc(array $over = []): array
{
    return $over + ['lc_number' => 'TEST-LC-1', 'issuing_bank' => 'Demo Bank', 'amount' => 1000, 'currency_id' => ordCurrency('USD'), 'issue_date' => today()->toDateString(),
        'expiry_date' => today()->addDays(60)->toDateString(), 'latest_shipment_date' => today()->addDays(40)->toDateString()];
}

function ordRoutes(): array
{
    $o = Order::first();
    $pi = ProformaInvoice::first();
    $po = PurchaseOrder::first();
    $lc = LetterOfCredit::first();

    return [
        ['get', '/api/v1/orders'], ['post', '/api/v1/orders'], ['get', '/api/v1/orders/export'], ['get', "/api/v1/orders/{$o->id}"], ['patch', "/api/v1/orders/{$o->id}"], ['delete', "/api/v1/orders/{$o->id}"],
        ['post', "/api/v1/orders/{$o->id}/confirm"], ['post', "/api/v1/orders/{$o->id}/cancel"], ['post', '/api/v1/quotations/'.Quotation::first()->id.'/order'],
        ['post', "/api/v1/orders/{$o->id}/proforma-invoice"], ['get', '/api/v1/proforma-invoices'], ['get', "/api/v1/proforma-invoices/{$pi->id}"], ['patch', "/api/v1/proforma-invoices/{$pi->id}"],
        ['delete', "/api/v1/proforma-invoices/{$pi->id}"], ['post', "/api/v1/proforma-invoices/{$pi->id}/issue"], ['post', "/api/v1/proforma-invoices/{$pi->id}/cancel"], ['get', "/api/v1/proforma-invoices/{$pi->id}/document"],
        ['post', "/api/v1/orders/{$o->id}/purchase-order"], ['get', '/api/v1/purchase-orders'], ['get', "/api/v1/purchase-orders/{$po->id}"], ['patch', "/api/v1/purchase-orders/{$po->id}"], ['delete', "/api/v1/purchase-orders/{$po->id}"],
        ['post', "/api/v1/purchase-orders/{$po->id}/issue"], ['post', "/api/v1/purchase-orders/{$po->id}/acknowledge"], ['post', "/api/v1/purchase-orders/{$po->id}/cancel"], ['get', "/api/v1/purchase-orders/{$po->id}/document"],
        ['post', "/api/v1/orders/{$o->id}/letter-of-credit"], ['get', '/api/v1/letters-of-credit'], ['get', "/api/v1/letters-of-credit/{$lc->id}"], ['patch', "/api/v1/letters-of-credit/{$lc->id}"],
        ['delete', "/api/v1/letters-of-credit/{$lc->id}"], ['post', "/api/v1/letters-of-credit/{$lc->id}/status"], ['post', "/api/v1/letters-of-credit/{$lc->id}/amendments"],
    ];
}

it('answers 401 anonymously and 403 without permission on every order, proforma, purchase order and LC route', function () {
    foreach (ordRoutes() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (ordRoutes() as [$method, $url]) {
        $this->json($method, $url, ['status' => 'closed'])->assertForbidden();
    }
});

it('makes an order from an accepted quotation, copying its buyer, terms and lines', function () {
    actingAsRole('boss', ORD_ALL);
    $q = $this->postJson('/api/v1/quotations', ['buyer_id' => Buyer::first()->id, 'currency_id' => ordCurrency('USD'), 'tax_percent' => 5, 'payment_term_id' => ordTerm('TT-ADV'), 'lines' => [
        ['item_id' => Item::where('code', 'I-CH-001')->value('id'), 'description' => 'Goods', 'qty' => 100, 'unit_price' => 10, 'cost_price' => 5, 'cost_currency_id' => ordCurrency('USD')]]])->assertCreated()->json('data');

    $this->postJson("/api/v1/quotations/{$q['id']}/order")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);   // not accepted yet
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk();
    $this->postJson("/api/v1/quotations/{$q['id']}/decision", ['outcome' => 'accepted'])->assertOk();

    $o = $this->postJson("/api/v1/quotations/{$q['id']}/order")->assertCreated()->json('data');

    expect($o['code'])->toStartWith('ORD-')->and($o['status'])->toBe('draft')->and($o['quotation_id'])->toBe($q['id'])->and($o['buyer_id'])->toBe($q['buyer_id'])
        ->and($o['total'])->toBe('1050.00')->and($o['lines'])->toHaveCount(1)->and($o['lines'][0]['cost_price'])->toBe('5.0000')->and($o['lines'][0]['qty_shipped'])->toBe('0.000');

    $this->postJson("/api/v1/quotations/{$q['id']}/order")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['quotation_id']]]); // one order per quotation
    $this->postJson('/api/v1/quotations/'.Order::first()->quotation_id.'/order')->assertStatus(422);                                              // the sample one has an order

    $this->postJson("/api/v1/orders/{$o['id']}/cancel")->assertOk();
    $this->postJson("/api/v1/quotations/{$q['id']}/order")->assertCreated();                                                                     // a cancelled order frees the quotation
});

it('creates, edits and deletes a draft order with exact totals, and names invalid fields', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordMake($this, ['tax_percent' => 5, 'discount_amount' => 100]);

    expect($o['subtotal'])->toBe('1000.00')->and($o['tax_amount'])->toBe('45.00')->and($o['total'])->toBe('945.00')->and($o['editable'])->toBeTrue()->and($o['order_date'])->toBe(today()->toDateString());

    $line = $o['lines'][0];
    $res = $this->patchJson("/api/v1/orders/{$o['id']}", ['discount_amount' => 0, 'tax_percent' => 0, 'buyer_po_ref' => 'PO-77', 'lines' => [
        ['id' => $line['id'], 'description' => 'Wetting agent', 'qty' => 10, 'unit_price' => 3], ['description' => 'Freight', 'qty' => 1, 'unit_price' => 250.5]]])->assertOk()->json('data');
    expect($res['total'])->toBe('280.50')->and($res['lines'])->toHaveCount(2)->and($res['buyer_po_ref'])->toBe('PO-77');

    $response = $this->postJson('/api/v1/orders', ['buyer_id' => 99999, 'currency_id' => 'x', 'lines' => [['description' => '', 'qty' => 0, 'unit_price' => -1]]])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['buyer_id', 'currency_id', 'lines.0.description', 'lines.0.qty', 'lines.0.unit_price']);
    $this->patchJson("/api/v1/orders/{$o['id']}", ['lines' => [['id' => 99999, 'description' => 'x', 'qty' => 1, 'unit_price' => 1]]])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines.0.id']]]);

    $this->deleteJson("/api/v1/orders/{$o['id']}")->assertNoContent();
});

it('shows and keeps the internal cost only for users with orders.view_cost', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordMake($this);
    expect($o['lines'][0])->toHaveKey('cost_price');

    actingAsRole('clerk', ['orders.view', 'orders.update']);
    $view = $this->getJson("/api/v1/orders/{$o['id']}")->assertOk()->json('data');
    expect($view['lines'][0])->not->toHaveKey('cost_price');

    $this->patchJson("/api/v1/orders/{$o['id']}", ['lines' => [['id' => $view['lines'][0]['id'], 'description' => 'Edited', 'qty' => 100, 'unit_price' => 11, 'cost_price' => 0.01]]])->assertOk();
    expect(OrderLine::find($view['lines'][0]['id'])->cost_price)->toBe('5.0000');
});

it('confirms a draft that has lines, and holds a letter-of-credit order until an accepted LC exists', function () {
    actingAsRole('boss', ORD_ALL);
    $empty = $this->postJson('/api/v1/orders', ['buyer_id' => Buyer::first()->id, 'currency_id' => ordCurrency('USD')])->assertCreated()->json('data');
    $this->postJson("/api/v1/orders/{$empty['id']}/confirm")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines']]]);

    $plain = ordMake($this);
    $this->postJson("/api/v1/orders/{$plain['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
    $this->postJson("/api/v1/orders/{$plain['id']}/confirm")->assertStatus(422);

    $lc = ordMake($this, ['payment_term_id' => ordTerm('LC-SIGHT')]);
    expect($lc['needs_lc'])->toBeTrue()->and($lc['lc_ready'])->toBeFalse();
    $this->postJson("/api/v1/orders/{$lc['id']}/confirm")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['letter_of_credit']]]);

    $id = $this->postJson("/api/v1/orders/{$lc['id']}/letter-of-credit", ordLc())->assertCreated()->json('data.id');
    $this->postJson("/api/v1/orders/{$lc['id']}/confirm")->assertStatus(422);                                                       // received is not accepted
    $this->postJson("/api/v1/letters-of-credit/{$id}/status", ['status' => 'accepted'])->assertOk();
    $this->postJson("/api/v1/orders/{$lc['id']}/confirm")->assertOk()->assertJsonPath('data.lc_ready', true);
});

it('refreshes a draft proforma invoice and cancels an issued one when a confirmed order changes', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordConfirmed($this);
    $pi = $this->postJson("/api/v1/orders/{$o['id']}/proforma-invoice")->assertCreated()->json('data');
    $line = $o['lines'][0];

    $res = $this->patchJson("/api/v1/orders/{$o['id']}", ['lines' => [['id' => $line['id'], 'description' => 'Goods', 'qty' => 100, 'unit_price' => 12]]])->assertOk();
    expect($res->json('meta.proforma_invoices_cancelled'))->toBe(0)->and(ProformaInvoice::find($pi['id'])->total)->toBe('1200.00')->and(ProformaInvoice::find($pi['id'])->status)->toBe('draft');

    $this->postJson("/api/v1/proforma-invoices/{$pi['id']}/issue")->assertOk();
    $res = $this->patchJson("/api/v1/orders/{$o['id']}", ['notes' => 'Changed after sending'])->assertOk();
    expect($res->json('meta.proforma_invoices_cancelled'))->toBe(1)->and(ProformaInvoice::find($pi['id'])->status)->toBe('cancelled');
    $this->postJson("/api/v1/orders/{$o['id']}/proforma-invoice")->assertCreated();                                                  // a fresh one can be made
});

it('fixes an order once a purchase order is issued, and refuses to cancel it until that is cancelled', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordConfirmed($this);
    $po = $this->postJson("/api/v1/orders/{$o['id']}/purchase-order", ['principal_id' => Principal::first()->id])->assertCreated()->json('data');
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/issue")->assertOk();

    expect(Order::find($o['id'])->status)->toBe('in_progress');
    $this->patchJson("/api/v1/orders/{$o['id']}", ['notes' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->postJson("/api/v1/orders/{$o['id']}/cancel")->assertStatus(422);
});

it('cancels a confirmed order with its proforma invoices and draft purchase orders', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordConfirmed($this);
    $pi = $this->postJson("/api/v1/orders/{$o['id']}/proforma-invoice")->assertCreated()->json('data.id');
    $po = $this->postJson("/api/v1/orders/{$o['id']}/purchase-order", ['principal_id' => Principal::first()->id])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/orders/{$o['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(ProformaInvoice::find($pi)->status)->toBe('cancelled')->and(PurchaseOrder::find($po)->status)->toBe('cancelled');
});

it('makes one live proforma invoice per confirmed order, locks it when issued, and prints it without the cost', function () {
    actingAsRole('boss', ORD_ALL);
    Settings::set(['bank_accounts' => [
        ['bank' => 'Euro Bank', 'account_name' => 'My Company', 'account_number' => '111', 'currency' => 'EUR'],
        ['bank' => 'Dollar Bank', 'account_name' => 'My Company', 'account_number' => '222', 'currency' => 'USD'],
    ]]);
    $draft = ordMake($this);
    $this->postJson("/api/v1/orders/{$draft['id']}/proforma-invoice")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);

    $o = ordConfirmed($this);
    $pi = $this->postJson("/api/v1/orders/{$o['id']}/proforma-invoice")->assertCreated()->json('data');
    expect($pi['code'])->toStartWith('PI-')->and($pi['status'])->toBe('draft')->and($pi['total'])->toBe('1000.00')->and($pi['lines'])->toHaveCount(1)
        ->and($pi['valid_until'])->toBe(today()->addDays(30)->toDateString());
    $this->postJson("/api/v1/orders/{$o['id']}/proforma-invoice")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['order_id']]]);

    $this->patchJson("/api/v1/proforma-invoices/{$pi['id']}", ['terms' => 'Pay in advance', 'valid_until' => '2020-01-01', 'pi_date' => '2019-01-01'])->assertOk();
    $this->postJson("/api/v1/proforma-invoices/{$pi['id']}/issue")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['valid_until']]]);
    $this->patchJson("/api/v1/proforma-invoices/{$pi['id']}", ['valid_until' => today()->addDays(10)->toDateString(), 'pi_date' => today()->toDateString()])->assertOk();

    $this->postJson("/api/v1/proforma-invoices/{$pi['id']}/issue")->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.bank.account_number', '222');
    $this->patchJson("/api/v1/proforma-invoices/{$pi['id']}", ['terms' => 'x'])->assertStatus(422);
    $this->deleteJson("/api/v1/proforma-invoices/{$pi['id']}")->assertStatus(422);

    $doc = $this->getJson("/api/v1/proforma-invoices/{$pi['id']}/document")->assertOk()->json('data');
    expect($doc['doc']['title'])->toBe('Proforma invoice')->and($doc['doc']['total'])->toBe('1000.00')->and($doc['bank']['account_number'])->toBe('222')->and($doc['party']['role'])->toBe('Bill to')
        ->and($doc['lines'])->toHaveCount(1)->and(json_encode($doc))->not->toContain('cost');

    $this->postJson("/api/v1/proforma-invoices/{$pi['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/proforma-invoices/{$pi['id']}/cancel")->assertStatus(422);
    $this->getJson("/api/v1/proforma-invoices?order_id={$o['id']}&status=cancelled")->assertOk()->assertJsonCount(1, 'data');
});

it('makes a purchase order priced from the order costs in the principal currency, and issues it only with prices', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordConfirmed($this, ['lines' => [
        ['description' => 'With cost', 'qty' => 100, 'unit_price' => 10, 'cost_price' => 80, 'cost_currency_id' => ordCurrency('USD')],
        ['description' => 'No cost', 'qty' => 5, 'unit_price' => 20],
    ]]);
    $principal = Principal::first()->id;

    $this->postJson("/api/v1/orders/{$o['id']}/purchase-order", [])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['principal_id']]]);
    $po = $this->postJson("/api/v1/orders/{$o['id']}/purchase-order", ['principal_id' => $principal, 'currency_id' => ordCurrency('EUR')])->assertCreated()->json('data');

    expect($po['code'])->toStartWith('PO-')->and($po['status'])->toBe('draft')->and($po['lines'])->toHaveCount(2)->and($po['lines'][0]['unit_price'])->toBe('73.8462')   // USD 80 -> EUR via BDT
        ->and($po['lines'][1]['unit_price'])->toBe('0.0000')->and($po['total'])->toBe('7384.62');
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/issue")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines']]]);

    $res = $this->patchJson("/api/v1/purchase-orders/{$po['id']}", ['terms' => 'Ex works', 'lines' => [['id' => $po['lines'][1]['id'], 'unit_price' => 15]]])->assertOk()->json('data');
    expect($res['total'])->toBe('7459.62');
    $this->patchJson("/api/v1/purchase-orders/{$po['id']}", ['lines' => [['id' => 99999, 'unit_price' => 1]]])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines.0.id']]]);

    $this->postJson("/api/v1/purchase-orders/{$po['id']}/acknowledge")->assertStatus(422);                                             // not issued yet
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/issue")->assertOk()->assertJsonPath('data.status', 'issued');
    $this->patchJson("/api/v1/purchase-orders/{$po['id']}", ['terms' => 'x'])->assertStatus(422);
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/acknowledge")->assertOk()->assertJsonPath('data.status', 'acknowledged');
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/cancel")->assertStatus(422);                                                  // the principal has confirmed it

    $doc = $this->getJson("/api/v1/purchase-orders/{$po['id']}/document")->assertOk()->json('data');
    expect($doc['doc']['title'])->toBe('Purchase order')->and($doc['doc']['currency'])->toBe('EUR')->and($doc['party']['role'])->toBe('To')->and($doc['bank'])->toBeNull();
});

it('lets only users with purchase_orders.issue issue a purchase order', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordConfirmed($this);
    $po = $this->postJson("/api/v1/orders/{$o['id']}/purchase-order", ['principal_id' => Principal::first()->id, 'currency_id' => ordCurrency('USD')])->assertCreated()->json('data');

    actingAsRole('buyer_desk', ['purchase_orders.view', 'purchase_orders.update']);
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/issue")->assertForbidden();
    $this->postJson("/api/v1/purchase-orders/{$po['id']}/cancel")->assertOk();
});

it('records a letter of credit with checked dates, and moves it on only along allowed steps', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordMake($this);

    $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc(['expiry_date' => today()->subDay()->toDateString()]))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['expiry_date']]]);
    $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc(['latest_shipment_date' => today()->addDays(90)->toDateString()]))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['latest_shipment_date']]]);
    $bad = $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ['amount' => 0])->assertStatus(422);
    expect(array_keys($bad->json('error.details')))->toEqualCanonicalizing(['lc_number', 'issuing_bank', 'amount', 'currency_id', 'issue_date', 'expiry_date']);

    $lc = $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc())->assertCreated()->assertJsonPath('data.status', 'received')->json('data');
    $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc())->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lc_number']]]);

    $this->patchJson("/api/v1/letters-of-credit/{$lc['id']}", ['issuing_bank' => 'Corrected Bank'])->assertOk()->assertJsonPath('data.issuing_bank', 'Corrected Bank');
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'expired'])->assertStatus(422);                           // expiry is by date only
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'accepted'])->assertOk()->assertJsonPath('data.status', 'accepted');
    $this->patchJson("/api/v1/letters-of-credit/{$lc['id']}", ['issuing_bank' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->deleteJson("/api/v1/letters-of-credit/{$lc['id']}")->assertStatus(422);
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'closed'])->assertOk();
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'accepted'])->assertStatus(422);                          // closed is final

    $gone = $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc(['lc_number' => 'TEST-LC-2']))->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/letters-of-credit/{$gone}")->assertNoContent();
});

it('records amendments in order and applies their new figures', function () {
    actingAsRole('boss', ORD_ALL);
    $o = ordMake($this);
    $lc = $this->postJson("/api/v1/orders/{$o['id']}/letter-of-credit", ordLc())->assertCreated()->json('data');

    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/amendments", ['description' => 'Too early'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'accepted'])->assertOk();

    $new = today()->addDays(90)->toDateString();
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/amendments", ['description' => 'Extended expiry and amount', 'new_amount' => 1200, 'new_expiry_date' => $new])->assertOk()
        ->assertJsonPath('data.status', 'amended')->assertJsonPath('data.amount', '1200.00')->assertJsonPath('data.expiry_date', $new)->assertJsonPath('data.amendments.0.amendment_no', 1);
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/amendments", ['description' => 'Shipment moved', 'new_latest_shipment_date' => today()->addDays(80)->toDateString()])->assertOk()->assertJsonPath('data.amendments.1.amendment_no', 2);
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/amendments", ['description' => 'Bad', 'new_latest_shipment_date' => today()->addDays(200)->toDateString()])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['new_latest_shipment_date']]]);
    $this->postJson("/api/v1/letters-of-credit/{$lc['id']}/amendments", [])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['description']]]);
});

it('marks letters of credit past their expiry as expired, and an amendment can revive one', function () {
    actingAsRole('boss', ORD_ALL);
    $lc = LetterOfCredit::first();
    $lc->update(['expiry_date' => today()->subDay()->toDateString(), 'latest_shipment_date' => today()->subDays(5)->toDateString()]);

    $this->artisan('letters-of-credit:expire')->assertSuccessful();
    expect($lc->fresh()->status)->toBe('expired');

    $this->postJson("/api/v1/letters-of-credit/{$lc->id}/amendments", ['description' => 'Renewed', 'new_expiry_date' => today()->subDay()->toDateString()])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['new_expiry_date']]]);
    $this->postJson("/api/v1/letters-of-credit/{$lc->id}/amendments", ['description' => 'Renewed', 'new_expiry_date' => today()->addDays(30)->toDateString()])->assertOk()->assertJsonPath('data.status', 'amended');
});

it('shows letter-of-credit dates in the calendar to those who may see them', function () {
    actingAsRole('boss', [...ORD_ALL, 'calendar.view']);
    $from = today()->toDateString();
    $to = today()->addDays(60)->toDateString();

    $events = collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->assertOk()->json('data'))->where('kind', 'lc');
    expect($events)->toHaveCount(2)->and($events->pluck('type')->sort()->values()->all())->toBe(['expiry', 'shipment'])->and($events->first()['link']['type'])->toBe('order');

    actingAsRole('plain', ['calendar.view']);
    expect(collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->json('data'))->where('kind', 'lc'))->toHaveCount(0);
});

it('lists, filters, sorts and exports orders and their documents', function () {
    actingAsRole('boss', ORD_ALL);
    ordMake($this);

    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/orders?status=in_progress')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.buyer_po_ref', 'SAMPLE-PO-001');
    $this->getJson('/api/v1/orders?search=SAMPLE-PO')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/orders?sort=-total&per_page=1')->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/orders?sort=notes')->assertStatus(422);
    $this->get('/api/v1/orders/export')->assertOk();
    $this->getJson('/api/v1/proforma-invoices?status=issued')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/purchase-orders?status=issued')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/letters-of-credit?status=accepted&expiring=1')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/letters-of-credit?status=accepted')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lc_number', 'SAMPLE-LC-0001');
    $this->getJson('/api/v1/letters-of-credit?sort=notes')->assertStatus(422);
});

it('seeds the sample order idempotently with its documents and menus', function () {
    $before = [Order::count(), ProformaInvoice::count(), PurchaseOrder::count(), LetterOfCredit::count()];

    $this->seed(OrdersModuleSeeder::class);

    expect([Order::count(), ProformaInvoice::count(), PurchaseOrder::count(), LetterOfCredit::count()])->toBe($before)->and($before)->toBe([1, 1, 1, 1])
        ->and(Menu::whereIn('path', ['/orders', '/proforma-invoices', '/purchase-orders', '/letters-of-credit'])->count())->toBe(4)
        ->and(Order::first()->status)->toBe('in_progress');
});

it('lets the licence switch the orders module off', function () {
    actingAsRole('boss', ORD_ALL);
    config(['licence.disabled' => ['orders']]);

    $this->getJson('/api/v1/orders')->assertNotFound();
    $this->getJson('/api/v1/letters-of-credit')->assertNotFound();
});
