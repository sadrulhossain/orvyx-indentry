<?php

use App\Models\Approval;
use App\Models\ApprovalRule;
use App\Models\Buyer;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Inspection;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Quotation;
use App\Models\User;
use Database\Seeders\ApprovalsModuleSeeder;
use Laravel\Passport\Passport;

const AP_ASK = ['quotations.view', 'quotations.create', 'quotations.update', 'quotations.send', 'quotations.view_cost', 'approvals.view', 'approvals.request'];
const AP_DECIDE = ['quotations.view', 'approvals.view', 'approvals.decide'];

beforeEach(fn () => $this->seed(ApprovalsModuleSeeder::class));

function apCurrency(string $code): int
{
    return Currency::where('code', $code)->value('id');
}

function apAs(User $user): void
{
    Passport::actingAs($user, [], 'api');
}

/** A draft quotation through the API; by default one line with a 15% discount, which trips the seeded discount rule. */
function apQuote(object $test, array $over = [], array $line = []): array
{
    return $test->postJson('/api/v1/quotations', $over + [
        'buyer_id' => Buyer::first()->id, 'currency_id' => apCurrency('USD'),
        'lines' => [$line + ['item_id' => Item::where('code', 'I-CH-001')->value('id'), 'description' => 'Sample wetting agent', 'qty' => 100, 'unit_price' => 10, 'discount_percent' => 15, 'cost_price' => 5, 'cost_currency_id' => apCurrency('USD')]],
    ])->assertCreated()->json('data');
}

function apRoutes(): array
{
    $rule = ApprovalRule::first();
    $q = Quotation::first();
    $approval = Approval::query()->first() ?? Approval::query()->create(['approvable_type' => 'quotation', 'approvable_id' => $q->id, 'status' => 'pending', 'requested_by' => User::factory()->create()->id, 'reasons' => [], 'fingerprint' => 'x']);

    return [
        ['get', '/api/v1/approval-rules'], ['post', '/api/v1/approval-rules'], ['get', "/api/v1/approval-rules/{$rule->id}"], ['patch', "/api/v1/approval-rules/{$rule->id}"], ['delete', "/api/v1/approval-rules/{$rule->id}"],
        ['get', '/api/v1/approvals'], ['post', "/api/v1/quotations/{$q->id}/approval"], ['post', "/api/v1/approvals/{$approval->id}/decision"], ['post', "/api/v1/approvals/{$approval->id}/withdraw"],
    ];
}

it('answers 401 anonymously and 403 without permission on every approval route', function () {
    foreach (apRoutes() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (apRoutes() as [$method, $url]) {
        $this->json($method, $url, ['outcome' => 'approved'])->assertForbidden();
    }
});

it('manages approval rules with validation, filters and sorting', function () {
    actingAsRole('boss', ['approval_rules.view', 'approval_rules.create', 'approval_rules.update', 'approval_rules.delete']);

    $this->getJson('/api/v1/approval-rules')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/approval-rules?trigger=margin_percent_under')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.trigger_label', 'Margin under (%)');
    $this->getJson('/api/v1/approval-rules?sort=document_type')->assertStatus(422);

    $response = $this->postJson('/api/v1/approval-rules', ['name' => '', 'trigger' => 'moon_phase', 'threshold' => -1])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['name', 'document_type', 'trigger', 'threshold']);
    $this->postJson('/api/v1/approval-rules', ['name' => 'Too much', 'document_type' => 'quotation', 'trigger' => 'discount_percent_over', 'threshold' => 150])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['threshold']]]);

    $id = $this->postJson('/api/v1/approval-rules', ['name' => 'Big orders', 'document_type' => 'quotation', 'trigger' => 'total_over', 'threshold' => 250000])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/approval-rules/{$id}", ['active' => false, 'threshold' => 300000])->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.threshold', '300000.00');
    $this->deleteJson("/api/v1/approval-rules/{$id}")->assertNoContent();
    expect(ApprovalRule::count())->toBe(2);
});

it('trips on a line discount, a quotation discount and a thin margin, and not otherwise', function () {
    actingAsRole('boss', AP_ASK);

    expect(apQuote($this, [], ['discount_percent' => 0])['approval'])->toMatchArray(['required' => false, 'reasons' => [], 'state' => 'none'])
        ->and(apQuote($this)['approval']['reasons'])->toBe(['Discount over 10%'])
        ->and(apQuote($this, ['discount_amount' => 150], ['discount_percent' => 0])['approval']['reasons'])->toBe(['Discount over 10%'])       // 150 of 1000 is 15%
        ->and(apQuote($this, ['discount_amount' => 100], ['discount_percent' => 0])['approval']['required'])->toBeFalse()                       // exactly 10% does not trip
        ->and(apQuote($this, [], ['discount_percent' => 0, 'cost_price' => 9.5])['approval']['reasons'])->toBe(['Margin under 10%'])           // 5% margin
        ->and(apQuote($this, ['lines' => [['description' => 'Free text', 'qty' => 1, 'unit_price' => 10]]])['approval']['required'])->toBeFalse(); // no cost, no margin to judge
});

it('compares the total in the base currency, and asks when no rate can convert it', function () {
    actingAsRole('boss', AP_ASK);
    ApprovalRule::query()->update(['active' => false]);
    ApprovalRule::query()->create(['name' => 'Over 500', 'document_type' => 'quotation', 'trigger' => 'total_over', 'threshold' => 500, 'active' => true]);
    $line = ['discount_percent' => 0];

    expect(apQuote($this, [], $line)['approval']['reasons'])->toBe(['Over 500'])                                                    // USD 1000, the base currency
        ->and(apQuote($this, ['currency_id' => apCurrency('BDT')], $line)['approval']['required'])->toBeFalse()                      // BDT 1000 is about USD 8
        ->and(apQuote($this, ['currency_id' => apCurrency('BDT')], $line + ['unit_price' => 1000])['approval']['required'])->toBeTrue() // BDT 100000 is about USD 833
        ->and(apQuote($this, ['currency_id' => apCurrency('EUR')], $line + ['unit_price' => 4])['approval']['required'])->toBeFalse();   // EUR 400 is about USD 433

    ExchangeRate::query()->where('from_currency_id', apCurrency('EUR'))->delete();

    expect(apQuote($this, ['currency_id' => apCurrency('EUR')], $line + ['unit_price' => 4])['approval']['required'])->toBeTrue();     // no rate: ask, to be safe
});

it('blocks sending until approved, lets it go once approved, and asks again when the quotation changes', function () {
    $seller = actingAsRole('seller', AP_ASK);
    $approver = actingAsRole('approver', AP_DECIDE);
    apAs($seller);
    $q = apQuote($this);

    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['approval']]]);
    $id = $this->postJson("/api/v1/quotations/{$q['id']}/approval", ['note' => 'Repeat business'])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.reasons', ['Discount over 10%'])->json('data.id');
    $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertStatus(422);                       // one request at a time
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertStatus(422);                           // still waiting
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'approved'])->assertForbidden();  // the requester is no decider
    expect($this->getJson("/api/v1/quotations/{$q['id']}")->json('data.approval.state'))->toBe('pending')->and($approver->notifications()->count())->toBe(1);

    apAs($approver);
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'maybe'])->assertStatus(422);
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'approved', 'note' => 'Fine'])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.decider.id', $approver->id);
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'rejected', 'note' => 'x'])->assertStatus(422); // already dealt with
    expect($seller->notifications()->count())->toBe(1);

    apAs($seller);
    $this->getJson("/api/v1/quotations/{$q['id']}")->assertJsonPath('data.approval.state', 'approved');

    // A change after approval makes it stale.
    $line = $this->getJson("/api/v1/quotations/{$q['id']}")->json('data.lines.0');
    $this->patchJson("/api/v1/quotations/{$q['id']}", ['lines' => [['id' => $line['id'], 'description' => $line['description'], 'qty' => 100, 'unit_price' => 9, 'discount_percent' => 15]]])->assertOk()->assertJsonPath('data.approval.state', 'stale');
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertStatus(422);

    $again = $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated()->json('data.id');
    apAs($approver);
    $this->postJson("/api/v1/approvals/{$again}/decision", ['outcome' => 'approved'])->assertOk();
    apAs($seller);
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk()->assertJsonPath('data.status', 'sent');
});

it('needs a reason to reject, shows it to the requester, and lets them ask again', function () {
    $seller = actingAsRole('seller', AP_ASK);
    $approver = actingAsRole('approver', AP_DECIDE);
    apAs($seller);
    $q = apQuote($this);
    $id = $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated()->json('data.id');

    apAs($approver);
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'rejected'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['note']]]);
    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'rejected', 'note' => 'Discount is too deep'])->assertOk()->assertJsonPath('data.status', 'rejected');

    apAs($seller);
    $this->getJson("/api/v1/quotations/{$q['id']}")->assertJsonPath('data.approval.state', 'rejected')->assertJsonPath('data.approval.decision_note', 'Discount is too deep');
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertStatus(422);
    $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated();
    expect($seller->notifications()->first()->data['body'] ?? '')->toContain('rejected');
});

it('does not let anyone decide their own request, and lets the requester withdraw it', function () {
    $both = actingAsRole('both', [...AP_ASK, 'approvals.decide']);
    $q = apQuote($this);
    $id = $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated()->json('data.id');

    $this->postJson("/api/v1/approvals/{$id}/decision", ['outcome' => 'approved'])->assertForbidden();

    actingAsRole('other', ['approvals.view', 'approvals.request']);
    $this->postJson("/api/v1/approvals/{$id}/withdraw")->assertForbidden();                            // someone else's request

    apAs($both);
    $this->postJson("/api/v1/approvals/{$id}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
    $this->postJson("/api/v1/approvals/{$id}/withdraw")->assertStatus(422);
    $this->getJson("/api/v1/quotations/{$q['id']}")->assertJsonPath('data.approval.state', 'none');
    $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated();                        // free to ask again

    actingAsRole(config('access.superadmin_role'));
    $own = $this->postJson('/api/v1/quotations/'.apQuote($this)['id'].'/approval')->assertCreated()->json('data.id');
    $this->postJson("/api/v1/approvals/{$own}/decision", ['outcome' => 'approved'])->assertOk();       // the superadmin is the one exception
});

it('refuses a request when no rule applies, or the quotation is not a draft', function () {
    actingAsRole('seller', AP_ASK);
    $plain = apQuote($this, [], ['discount_percent' => 0]);
    $this->postJson("/api/v1/quotations/{$plain['id']}/approval")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['approval']]]);

    $q = apQuote($this, [], ['discount_percent' => 5, 'cost_price' => 9.9]);
    Quotation::whereKey($q['id'])->update(['status' => 'sent']);
    $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
});

it('lists approval requests, newest first, with filters', function () {
    $seller = actingAsRole('seller', AP_ASK);
    $q = apQuote($this);
    $this->postJson("/api/v1/quotations/{$q['id']}/approval")->assertCreated();

    $this->getJson('/api/v1/approvals?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.quotation.label', $q['label'])->assertJsonPath('data.0.requester.id', $seller->id);
    $this->getJson('/api/v1/approvals?mine=1')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/approvals?status=approved')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/approvals?quotation_id={$q['id']}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/approvals?sort=reasons')->assertStatus(422);

    actingAsRole('someone', ['approvals.view']);
    $this->getJson('/api/v1/approvals?mine=1')->assertOk()->assertJsonCount(0, 'data');
});

it('does not hold quotations back when the licence switches approvals off', function () {
    actingAsRole('seller', AP_ASK);
    $q = apQuote($this);
    config(['licence.disabled' => ['approvals']]);

    $this->getJson('/api/v1/approvals')->assertNotFound();
    $this->getJson("/api/v1/quotations/{$q['id']}")->assertOk()->assertJsonMissingPath('data.approval');
    $this->postJson("/api/v1/quotations/{$q['id']}/send")->assertOk()->assertJsonPath('data.status', 'sent');
});

it('seeds the samples idempotently with their menus', function () {
    $before = [ApprovalRule::count(), Inspection::count()];

    $this->seed(ApprovalsModuleSeeder::class);

    expect([ApprovalRule::count(), Inspection::count()])->toBe($before)->and($before)->toBe([2, 3])
        ->and(Menu::whereIn('path', ['/approvals', '/inspections', '/approval-rules'])->count())->toBe(3);
});
