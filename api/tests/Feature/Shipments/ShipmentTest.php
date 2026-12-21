<?php

use App\Models\Buyer;
use App\Models\Currency;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Order;
use App\Models\PaymentTerm;
use App\Models\Principal;
use App\Models\Shipment;
use Database\Seeders\ShipmentsModuleSeeder;

const SHP_ALL = [
    'orders.view', 'orders.create', 'orders.update', 'orders.confirm', 'purchase_orders.view', 'purchase_orders.create', 'letters_of_credit.view', 'letters_of_credit.create', 'letters_of_credit.update',
    'shipments.view', 'shipments.create', 'shipments.update', 'shipments.delete', 'shipments.ship', 'calendar.view',
];

beforeEach(fn () => $this->seed(ShipmentsModuleSeeder::class));

/** A confirmed order of 100 units (one line) with no letter of credit. */
function shpOrder(object $test, int $qty = 100): array
{
    $order = $test->postJson('/api/v1/orders', [
        'buyer_id' => Buyer::first()->id, 'currency_id' => Currency::where('code', 'USD')->value('id'), 'payment_term_id' => PaymentTerm::where('code', 'TT-ADV')->value('id'),
        'lines' => [['item_id' => Item::where('code', 'I-CH-001')->value('id'), 'description' => 'Sample wetting agent', 'qty' => $qty, 'unit_price' => 10]],
    ])->assertCreated()->json('data');
    $test->postJson("/api/v1/orders/{$order['id']}/confirm")->assertOk();

    return $order;
}

function shpLineId(array $order): int
{
    return Order::findOrFail($order['id'])->lines()->value('id');
}

/** An accepted letter of credit for the order, with the given overrides. */
function shpLc(object $test, array $order, array $over = []): void
{
    $lc = $test->postJson("/api/v1/orders/{$order['id']}/letter-of-credit", $over + [
        'lc_number' => 'SHP-LC-1', 'issuing_bank' => 'Demo Bank', 'amount' => 1000, 'currency_id' => $order['currency_id'], 'issue_date' => today()->toDateString(),
        'expiry_date' => today()->addDays(60)->toDateString(), 'latest_shipment_date' => today()->addDays(40)->toDateString(), 'tolerance_percent' => 5,
    ])->assertCreated()->json('data');
    $test->postJson("/api/v1/letters-of-credit/{$lc['id']}/status", ['status' => 'accepted'])->assertOk();
}

function shpPlan(object $test, array $order, int|float $qty = 100, array $over = []): array
{
    return $test->postJson("/api/v1/orders/{$order['id']}/shipment", $over + ['lines' => [['order_line_id' => shpLineId($order), 'qty' => $qty]]])->assertCreated()->json('data');
}

function shpMove(object $test, array $shipment, string $to, array $body = [])
{
    return $test->postJson("/api/v1/shipments/{$shipment['id']}/status", ['status' => $to] + $body);
}

function shpSail(object $test, array $shipment): void
{
    $test->patchJson("/api/v1/shipments/{$shipment['id']}", ['bl_awb_number' => 'BL-1'])->assertOk();
    shpMove($test, $shipment, 'booked')->assertOk();
    shpMove($test, $shipment, 'shipped')->assertOk();
}

function shpRoutes(): array
{
    $s = Shipment::first();

    return [
        ['post', '/api/v1/orders/'.Order::first()->id.'/shipment'], ['get', '/api/v1/shipments'], ['get', "/api/v1/shipments/{$s->id}"], ['patch', "/api/v1/shipments/{$s->id}"],
        ['delete', "/api/v1/shipments/{$s->id}"], ['post', "/api/v1/shipments/{$s->id}/status"], ['post', "/api/v1/shipments/{$s->id}/cancel"], ['get', "/api/v1/shipments/{$s->id}/document"],
    ];
}

it('answers 401 anonymously and 403 without permission on every shipment route', function () {
    foreach (shpRoutes() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (shpRoutes() as [$method, $url]) {
        $this->json($method, $url, ['status' => 'booked'])->assertForbidden();
    }
});

it('plans a shipment against a confirmed order with the standard papers', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);

    $s = shpPlan($this, $order, 40);

    expect($s['code'])->toStartWith('SH-')->and($s['status'])->toBe('planned')->and($s['lines'])->toHaveCount(1)
        ->and($s['lines'][0]['qty'])->toBe('40.000')->and($s['lines'][0]['remaining'])->toBe('100.000')
        ->and(collect($s['documents'])->pluck('kind')->all())->toBe(array_keys(config('shipments.documents')))
        ->and(collect($s['documents'])->firstWhere('kind', 'commercial_invoice')['required'])->toBeTrue()
        ->and(collect($s['documents'])->firstWhere('kind', 'insurance')['required'])->toBeFalse();
});

it('refuses a shipment for a draft order, with no lines, or for a line of another order', function () {
    actingAsRole('boss', SHP_ALL);
    $draft = $this->postJson('/api/v1/orders', [
        'buyer_id' => Buyer::first()->id, 'currency_id' => Currency::where('code', 'USD')->value('id'),
        'lines' => [['description' => 'Loose line', 'qty' => 5, 'unit_price' => 1]],
    ])->assertCreated()->json('data');
    $order = shpOrder($this);

    $this->postJson("/api/v1/orders/{$draft['id']}/shipment", ['lines' => [['order_line_id' => Order::find($draft['id'])->lines()->value('id'), 'qty' => 1]]])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => []])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['lines']]]);
    $this->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => [['order_line_id' => Order::find($draft['id'])->lines()->value('id'), 'qty' => 1]]])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['lines.0.order_line_id']]]);
});

it('caps the quantity across shipments at the ordered quantity, plus the tolerance of an accepted letter of credit', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $line = shpLineId($order);

    shpPlan($this, $order, 70);
    $this->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => [['order_line_id' => $line, 'qty' => 31]]])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['lines.0.qty']]]);
    $second = shpPlan($this, $order, 30);

    // Cancelling the second frees its quantity again.
    $this->postJson("/api/v1/shipments/{$second['id']}/cancel")->assertOk();
    shpPlan($this, $order, 30);

    shpLc($this, $order);
    $this->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => [['order_line_id' => $line, 'qty' => 5]]])->assertCreated();
    $over = $this->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => [['order_line_id' => $line, 'qty' => 1]]])->assertUnprocessable();
    expect($over->json('error.details')['lines.0.qty'][0])->toContain('can still be shipped');
});

it('books only with lines, ships only with a B/L or AWB number, and walks the statuses in order', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $s = shpPlan($this, $order, 100);

    shpMove($this, $s, 'shipped')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
    shpMove($this, $s, 'booked')->assertOk()->assertJsonPath('data.status', 'booked');
    shpMove($this, $s, 'shipped')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['bl_awb_number']]]);

    $this->patchJson("/api/v1/shipments/{$s['id']}", ['bl_awb_number' => 'BL-9'])->assertOk();
    shpMove($this, $s, 'shipped', ['on' => today()->addDay()->toDateString()])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['on']]]);
    shpMove($this, $s, 'shipped')->assertOk()->assertJsonPath('data.shipped_on', today()->toDateString())
        ->assertJsonPath('meta.missing_documents.0', 'Commercial invoice');
    shpMove($this, $s, 'delivered')->assertUnprocessable();
    shpMove($this, $s, 'arrived')->assertOk()->assertJsonPath('data.arrived_on', today()->toDateString());
    shpMove($this, $s, 'delivered')->assertOk();
    $this->postJson("/api/v1/shipments/{$s['id']}/cancel")->assertUnprocessable();
    $this->patchJson("/api/v1/shipments/{$s['id']}", ['carrier' => 'X'])->assertUnprocessable();
});

it('counts shipped quantities on the order and completes it when every line is fully shipped', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $this->postJson("/api/v1/orders/{$order['id']}/purchase-order", ['principal_id' => Principal::first()->id])->assertCreated();
    Order::whereKey($order['id'])->update(['status' => 'in_progress']);
    $line = Order::find($order['id'])->lines()->first();

    $first = shpPlan($this, $order, 60);
    shpSail($this, $first);
    expect($line->fresh()->qty_shipped)->toBe('60.000')->and(Order::find($order['id'])->status)->toBe('in_progress');

    $second = shpPlan($this, $order, 40);
    expect($line->fresh()->qty_shipped)->toBe('60.000');
    shpSail($this, $second);
    expect($line->fresh()->qty_shipped)->toBe('100.000')->and(Order::find($order['id'])->status)->toBe('completed');

    $this->postJson("/api/v1/shipments/{$second['id']}/cancel")->assertOk();
    expect($line->fresh()->qty_shipped)->toBe('60.000')->and(Order::find($order['id'])->status)->toBe('in_progress');
});

it('treats a line as fully shipped within the letter-of-credit tolerance', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    shpLc($this, $order);
    Order::whereKey($order['id'])->update(['status' => 'in_progress']);

    shpSail($this, shpPlan($this, $order, 96));

    expect(Order::find($order['id'])->status)->toBe('completed');
});

it('checks the accepted letter of credit when a shipment sails', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    shpLc($this, $order, ['latest_shipment_date' => today()->addDays(5)->toDateString(), 'partial_shipment_allowed' => false, 'transshipment_allowed' => false]);

    $partial = shpPlan($this, $order, 50);
    $this->patchJson("/api/v1/shipments/{$partial['id']}", ['bl_awb_number' => 'BL-2'])->assertOk();
    shpMove($this, $partial, 'booked')->assertOk();
    shpMove($this, $partial, 'shipped')->assertUnprocessable()->assertJsonPath('error.details.status.0', fn ($m) => str_contains($m, 'partial shipment'));
    $this->postJson("/api/v1/shipments/{$partial['id']}/cancel")->assertOk();

    $full = shpPlan($this, $order, 100, ['transhipment' => true, 'bl_awb_number' => 'BL-3']);
    shpMove($this, $full, 'booked')->assertOk();
    shpMove($this, $full, 'shipped')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['transhipment']]]);
    $this->patchJson("/api/v1/shipments/{$full['id']}", ['transhipment' => false])->assertOk();
    shpMove($this, $full, 'shipped', ['on' => today()->toDateString()])->assertOk();
});

it('refuses a sailing after the latest shipment date of the letter of credit', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    shpLc($this, $order, ['issue_date' => today()->subDays(10)->toDateString(), 'latest_shipment_date' => today()->subDay()->toDateString(), 'expiry_date' => today()->addDays(20)->toDateString()]);
    $s = shpPlan($this, $order, 100, ['bl_awb_number' => 'BL-4']);
    shpMove($this, $s, 'booked')->assertOk();

    shpMove($this, $s, 'shipped')->assertUnprocessable()->assertJsonPath('error.details.status.0', fn ($m) => str_contains($m, 'requires shipment by'));
    shpMove($this, $s, 'shipped', ['on' => today()->subDays(3)->toDateString()])->assertOk();
});

it('needs the ship permission to sail, but only update to book', function () {
    actingAsRole('clerk', ['orders.view', 'orders.create', 'orders.update', 'orders.confirm', 'shipments.view', 'shipments.create', 'shipments.update']);
    $order = shpOrder($this);
    $s = shpPlan($this, $order, 100, ['bl_awb_number' => 'BL-5']);

    shpMove($this, $s, 'booked')->assertOk();
    shpMove($this, $s, 'shipped')->assertForbidden();
    $this->deleteJson("/api/v1/shipments/{$s['id']}")->assertForbidden();
});

it('locks the lines once sailed and keeps the checklist to the shipment', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $s = shpPlan($this, $order, 100);
    $doc = collect($s['documents'])->firstWhere('kind', 'packing_list');

    $this->patchJson("/api/v1/shipments/{$s['id']}", ['documents' => [['id' => 999999, 'kind' => 'insurance']]])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['documents.0.id']]]);
    $this->patchJson("/api/v1/shipments/{$s['id']}", ['documents' => [['id' => $doc['id'], 'kind' => 'packing_list', 'received' => true, 'reference' => 'PL-1'], ['kind' => 'other', 'required' => false]]])
        ->assertOk()->assertJsonCount(2, 'data.documents')->assertJsonPath('data.documents.0.received', true)->assertJsonPath('data.documents.0.reference', 'PL-1');

    shpSail($this, $s);
    $this->patchJson("/api/v1/shipments/{$s['id']}", ['lines' => [['order_line_id' => shpLineId($order), 'qty' => 10]]])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->patchJson("/api/v1/shipments/{$s['id']}", ['tracking_ref' => 'TRK-1'])->assertOk()->assertJsonPath('data.tracking_ref', 'TRK-1');
});

it('deletes a planned shipment only', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $a = shpPlan($this, $order, 10);
    $b = shpPlan($this, $order, 10);
    shpMove($this, $b, 'booked')->assertOk();

    $this->deleteJson("/api/v1/shipments/{$b['id']}")->assertUnprocessable();
    $this->deleteJson("/api/v1/shipments/{$a['id']}")->assertNoContent();
    expect(Shipment::find($a['id']))->toBeNull();
});

it('prints a packing list with quantities and packages but no prices', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $s = shpPlan($this, $order, 25, ['gross_weight' => 120.5, 'packages_total' => 3]);

    $doc = $this->getJson("/api/v1/shipments/{$s['id']}/document")->assertOk()->json('data');

    expect($doc['doc']['title'])->toBe('Packing list')->and($doc['party']['role'])->toBe('Consignee')->and($doc['lines'])->toHaveCount(1)
        ->and($doc['lines'][0])->toHaveKey('packages')->not->toHaveKey('unit_price')->not->toHaveKey('line_total')
        ->and($doc['doc']['weights']['packages'])->toBe(3)->and($doc['bank'])->toBeNull();
});

it('lists, filters and sorts shipments and flags the overdue ones', function () {
    actingAsRole('boss', SHP_ALL);
    $order = shpOrder($this);
    $late = shpPlan($this, $order, 10, ['etd' => today()->subDays(20)->toDateString(), 'eta' => today()->subDays(2)->toDateString()]);
    shpMove($this, $late, 'booked')->assertOk();
    shpPlan($this, $order, 10, ['eta' => today()->addDays(9)->toDateString()]);

    $this->getJson('/api/v1/shipments?overdue=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $late['id'])->assertJsonPath('data.0.overdue', true);
    $this->getJson("/api/v1/shipments?order_id={$order['id']}&status=planned")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/shipments?mode=air')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/shipments?sort=eta')->assertOk();
    $this->getJson('/api/v1/shipments?sort=bogus')->assertUnprocessable();
});

it('shows departures and arrivals in the calendar', function () {
    actingAsRole('boss', SHP_ALL);
    $from = today()->toDateString();
    $to = today()->addDays(40)->toDateString();

    $events = collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->assertOk()->json('data'))->where('kind', 'shipment');

    expect($events->pluck('type')->sort()->values()->all())->toBe(['eta', 'etd'])->and($events->first()['link']['type'])->toBe('shipment');
});

it('seeds the sample shipment idempotently with its checklist and menu', function () {
    $this->seed(ShipmentsModuleSeeder::class);

    expect(Shipment::count())->toBe(1)->and(Shipment::first()->status)->toBe('booked')->and(Shipment::first()->documents()->count())->toBe(count(config('shipments.documents')))
        ->and(Menu::where('path', '/shipments')->count())->toBe(1);
});

it('lets the licence switch the shipments module off', function () {
    actingAsRole('boss', SHP_ALL);
    config(['licence.disabled' => ['shipments']]);

    $this->getJson('/api/v1/shipments')->assertNotFound();
});
