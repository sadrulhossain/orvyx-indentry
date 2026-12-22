<?php

use App\Models\Buyer;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Currency;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Order;
use App\Models\PaymentTerm;
use App\Models\Principal;
use App\Models\Shipment;
use App\Services\CommissionService;
use Database\Seeders\CommissionModuleSeeder;

const CM_ALL = [
    'orders.view', 'orders.create', 'orders.update', 'orders.confirm', 'shipments.view', 'shipments.create', 'shipments.update', 'shipments.ship',
    'commission_rules.view', 'commission_rules.create', 'commission_rules.update', 'commission_rules.delete', 'commissions.view', 'commissions.accrue',
];

beforeEach(function () {
    $this->seed(CommissionModuleSeeder::class);
    // Start from a clean slate: the seeder's demo shipment and accruals are not what these tests count.
    Commission::query()->delete();
    Shipment::query()->update(['status' => 'booked', 'shipped_on' => null]);
    CommissionRule::query()->delete();
});

/** A planned shipment for a new confirmed order of 100 units at 10 with a 10% line discount, for the first principal. */
function cmShipment(object $test): array
{
    $order = $test->postJson('/api/v1/orders', [
        'buyer_id' => Buyer::first()->id, 'currency_id' => Currency::where('code', 'USD')->value('id'), 'payment_term_id' => PaymentTerm::where('code', 'TT-ADV')->value('id'),
        'principal_id' => cmPrincipal(),
        'lines' => [['item_id' => Item::where('code', 'I-CH-001')->value('id'), 'description' => 'Sample wetting agent', 'qty' => 100, 'unit_price' => 10, 'discount_percent' => 10]],
    ])->assertCreated()->json('data');
    $test->postJson("/api/v1/orders/{$order['id']}/confirm")->assertOk();
    $lineId = Order::findOrFail($order['id'])->lines()->value('id');

    return $test->postJson("/api/v1/orders/{$order['id']}/shipment", ['lines' => [['order_line_id' => $lineId, 'qty' => 40]]])->assertCreated()->json('data');
}

/** The principal of the sample item: its lines accrue under rules for this principal. */
function cmPrincipal(): int
{
    return Item::where('code', 'I-CH-001')->value('principal_id') ?? Principal::first()->id;
}

function cmRule(array $over = []): CommissionRule
{
    return CommissionRule::query()->create($over + ['name' => 'Rule', 'rate_percent' => 5, 'sales_share_percent' => 0, 'active' => true]);
}

function cmSail(object $test, array $shipment): void
{
    $test->postJson("/api/v1/shipments/{$shipment['id']}/status", ['status' => 'booked'])->assertOk();
    $test->patchJson("/api/v1/shipments/{$shipment['id']}", ['bl_awb_number' => 'BL-1'])->assertOk();
    $test->postJson("/api/v1/shipments/{$shipment['id']}/status", ['status' => 'shipped'])->assertOk();
}

it('refuses anonymous and permission-less callers', function () {
    $this->getJson('/api/v1/commission-rules')->assertUnauthorized();
    $this->getJson('/api/v1/commissions')->assertUnauthorized();

    actingAsRole('cm-none', ['orders.view']);
    $this->getJson('/api/v1/commission-rules')->assertForbidden();
    $this->postJson('/api/v1/commission-rules', ['name' => 'x', 'rate_percent' => 5])->assertForbidden();
    $this->getJson('/api/v1/commissions')->assertForbidden();
    $this->postJson('/api/v1/shipments/'.Shipment::query()->value('id').'/commissions/recalculate')->assertForbidden();
});

it('creates, edits and deletes rules and validates them', function () {
    actingAsRole('cm-all', CM_ALL);

    $this->postJson('/api/v1/commission-rules', [])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['name', 'rate_percent']]]);
    $this->postJson('/api/v1/commission-rules', ['name' => 'x', 'rate_percent' => 101])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['rate_percent']]]);
    $this->postJson('/api/v1/commission-rules', ['name' => 'x', 'rate_percent' => 5, 'valid_from' => '2026-05-01', 'valid_to' => '2026-04-01'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['valid_to']]]);

    $id = $this->postJson('/api/v1/commission-rules', ['name' => 'Five', 'rate_percent' => 5, 'principal_id' => cmPrincipal()])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/commission-rules/{$id}", ['rate_percent' => 6.5])->assertOk()->assertJsonPath('data.rate_percent', '6.5000');
    $this->getJson('/api/v1/commission-rules?principal_id='.cmPrincipal())->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/commission-rules/{$id}")->assertNoContent();
});

it('picks the most specific rule that is active and in date', function () {
    $principal = Principal::findOrFail(cmPrincipal());
    $general = cmRule(['name' => 'General', 'rate_percent' => 3]);
    $specific = cmRule(['name' => 'Principal', 'rate_percent' => 7, 'principal_id' => $principal->id]);
    cmRule(['name' => 'Off', 'rate_percent' => 9, 'principal_id' => $principal->id, 'active' => false]);
    cmRule(['name' => 'Expired', 'rate_percent' => 9, 'principal_id' => $principal->id, 'valid_to' => today()->subDay()->toDateString()]);

    expect(CommissionService::ruleFor($principal->id, null, today())->id)->toBe($specific->id)
        ->and(CommissionService::ruleFor($principal->id + 999, null, today())->id)->toBe($general->id);
});

it('accrues commission when a shipment sails, with the share for the sales person', function () {
    actingAsRole('cm-all', CM_ALL);
    cmRule(['name' => 'Seven', 'rate_percent' => 7, 'sales_share_percent' => 30, 'principal_id' => cmPrincipal()]);
    $shipment = cmShipment($this);

    $this->getJson('/api/v1/commissions')->assertOk()->assertJsonCount(0, 'data');
    cmSail($this, $shipment);

    // 40 units x 10 less 10% = 360.00; 7% = 25.20; 30% of that = 7.56 (an order with no sales person has no share).
    $row = Commission::query()->where('shipment_id', $shipment['id'])->firstOrFail();
    expect($row->base_amount)->toBe('360.00')->and($row->amount)->toBe('25.20')->and($row->rule_name)->toBe('Seven')->and($row->status)->toBe('accrued');
    expect($row->sales_amount)->toBe($row->sales_person_id === null ? '0.00' : '7.56');

    $this->getJson('/api/v1/commissions?shipment_id='.$shipment['id'])->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.totals.0.currency', 'USD')->assertJsonPath('meta.totals.0.amount', '25.20');

    // Arriving does not accrue twice, and editing the rule does not rewrite what was earned.
    CommissionRule::query()->update(['rate_percent' => 10]);
    $this->postJson("/api/v1/shipments/{$shipment['id']}/status", ['status' => 'arrived'])->assertOk();
    expect(Commission::query()->where('shipment_id', $shipment['id'])->count())->toBe(1)
        ->and(Commission::query()->where('shipment_id', $shipment['id'])->value('amount'))->toBe('25.20');

    // Recalculate redoes open accruals under today's rules.
    $this->postJson("/api/v1/shipments/{$shipment['id']}/commissions/recalculate")->assertOk()->assertJsonPath('data.0.amount', '36.00');
});

it('accrues nothing without a rule, and cancels commission when the shipment is cancelled', function () {
    actingAsRole('cm-all', CM_ALL);
    $shipment = cmShipment($this);
    cmSail($this, $shipment);
    expect(Commission::query()->count())->toBe(0);

    $this->postJson("/api/v1/shipments/{$shipment['id']}/commissions/recalculate")->assertOk()->assertJsonCount(0, 'data');

    cmRule();
    $this->postJson("/api/v1/shipments/{$shipment['id']}/commissions/recalculate")->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/shipments/{$shipment['id']}/cancel")->assertOk();
    expect(Commission::query()->value('status'))->toBe('cancelled');
    $this->getJson('/api/v1/commissions?status=cancelled')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.totals', []);
});

it('refuses to recalculate a shipment that has not left', function () {
    actingAsRole('cm-all', CM_ALL);
    $shipment = cmShipment($this);

    $this->postJson("/api/v1/shipments/{$shipment['id']}/commissions/recalculate")->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
});

it('is switched off with the licence module', function () {
    actingAsRole('cm-all', CM_ALL);
    config(['licence.disabled' => ['commission']]);

    $this->getJson('/api/v1/commission-rules')->assertNotFound();
});

it('seeds idempotently with the menu entries and a demo accrual', function () {
    $this->seed(CommissionModuleSeeder::class);
    $this->seed(CommissionModuleSeeder::class);

    expect(Menu::query()->where('path', '/commissions')->count())->toBe(1)
        ->and(Menu::query()->where('path', '/commission-rules')->count())->toBe(1)
        ->and(CommissionRule::query()->where('name', 'Standard 5%')->count())->toBe(1);
});
