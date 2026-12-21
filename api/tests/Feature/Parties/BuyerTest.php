<?php

use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\BuyerAssignment;
use App\Models\Country;
use App\Models\SalesPerson;
use Database\Seeders\PartiesModuleSeeder;
use Illuminate\Database\QueryException;

const BUYER_ALL = ['buyers.view', 'buyers.create', 'buyers.update', 'buyers.delete', 'buyers.assign', 'sales_persons.view'];

beforeEach(fn () => $this->seed(PartiesModuleSeeder::class));

function aBuyer(array $over = []): Buyer
{
    return Buyer::query()->create($over + ['code' => 'T'.random_int(1000, 9999), 'name' => 'Test Buyer', 'status' => 'active']);
}

it('requires authentication on every buyer route', function () {
    $b = Buyer::first();

    foreach ([['get', '/api/v1/buyers'], ['post', '/api/v1/buyers'], ['get', "/api/v1/buyers/{$b->id}"], ['patch', "/api/v1/buyers/{$b->id}"], ['delete', "/api/v1/buyers/{$b->id}"],
        ['get', '/api/v1/buyers/export'], ['get', "/api/v1/buyers/{$b->id}/factories"], ['post', "/api/v1/buyers/{$b->id}/factories"],
        ['get', "/api/v1/buyers/{$b->id}/assignments"], ['post', "/api/v1/buyers/{$b->id}/assignments"], ['post', "/api/v1/buyers/{$b->id}/transfer"],
        ['get', "/api/v1/buyers/{$b->id}/contacts"], ['post', "/api/v1/buyers/{$b->id}/contacts"]] as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }
});

it('forbids every buyer action without the permission, before validating', function () {
    actingAsRole('nobody');
    $b = Buyer::first();
    $factory = $b->factories()->first();
    $contact = $b->contacts()->first();

    foreach ([['get', '/api/v1/buyers'], ['post', '/api/v1/buyers'], ['get', "/api/v1/buyers/{$b->id}"], ['patch', "/api/v1/buyers/{$b->id}"], ['delete', "/api/v1/buyers/{$b->id}"],
        ['get', '/api/v1/buyers/export'], ['get', "/api/v1/buyers/{$b->id}/factories"], ['post', "/api/v1/buyers/{$b->id}/factories"],
        ['patch', "/api/v1/factories/{$factory->id}"], ['delete', "/api/v1/factories/{$factory->id}"],
        ['get', "/api/v1/buyers/{$b->id}/assignments"], ['post', "/api/v1/buyers/{$b->id}/assignments"], ['post', "/api/v1/buyers/{$b->id}/transfer"],
        ['get', "/api/v1/buyers/{$b->id}/contacts"], ['post', "/api/v1/buyers/{$b->id}/contacts"],
        ['patch', "/api/v1/contacts/{$contact->id}"], ['delete', "/api/v1/contacts/{$contact->id}"]] as [$method, $url]) {
        $this->json($method, $url, ['name' => '', 'code' => '', 'sales_person_id' => 'x'])->assertForbidden();
    }
});

it('lets a view-only user read but not write', function () {
    actingAsRole('readonly', ['buyers.view']);
    $b = Buyer::first();

    $this->getJson('/api/v1/buyers')->assertOk();
    $this->getJson("/api/v1/buyers/{$b->id}")->assertOk()->assertJsonPath('data.code', $b->code);
    $this->getJson("/api/v1/buyers/{$b->id}/assignments")->assertOk();
    $this->postJson('/api/v1/buyers', ['code' => 'X1', 'name' => 'X', 'status' => 'active'])->assertForbidden();
    $this->patchJson("/api/v1/buyers/{$b->id}", ['name' => 'Y'])->assertForbidden();
    $this->deleteJson("/api/v1/buyers/{$b->id}")->assertForbidden();
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => 1, 'reason' => 'x'])->assertForbidden();
});

it('creates, shows, updates and soft-deletes a buyer and audits each step', function () {
    actingAsRole('boss', BUYER_ALL);
    $bd = Country::where('code', 'BD')->value('id');

    $id = $this->postJson('/api/v1/buyers', ['code' => 'NEW1', 'name' => 'New Buyer', 'status' => 'prospect', 'country_id' => $bd, 'address' => 'Somewhere'])
        ->assertSuccessful()->assertJsonPath('data.country.code', 'BD')->assertJsonPath('data.sales_person', null)->json('data.id');
    $this->patchJson("/api/v1/buyers/{$id}", ['status' => 'active', 'notes' => 'Pays on time'])->assertOk()->assertJsonPath('data.status', 'active');
    $this->deleteJson("/api/v1/buyers/{$id}")->assertNoContent();

    expect(Buyer::find($id))->toBeNull()->and(Buyer::withTrashed()->find($id))->not->toBeNull()
        ->and(AuditLog::where(['auditable_type' => 'Buyer', 'auditable_id' => (string) $id])->pluck('event')->unique()->sort()->values()->all())->toBe(['created', 'deleted', 'updated']);
    $this->getJson("/api/v1/buyers/{$id}")->assertNotFound();
});

it('keeps buyer codes unique among live buyers', function () {
    actingAsRole('boss', BUYER_ALL);
    $body = ['code' => 'B001', 'name' => 'Duplicate', 'status' => 'active'];

    $this->postJson('/api/v1/buyers', $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);

    $other = aBuyer(['code' => 'UNQ1']);
    $this->patchJson("/api/v1/buyers/{$other->id}", ['code' => 'B001'])->assertStatus(422);
    $this->patchJson("/api/v1/buyers/{$other->id}", ['code' => 'UNQ1', 'name' => 'Same code is fine'])->assertOk();

    $this->deleteJson('/api/v1/buyers/'.Buyer::where('code', 'B001')->value('id'))->assertNoContent();
    $this->postJson('/api/v1/buyers', $body)->assertSuccessful(); // the code is free again
});

it('validates a buyer and names the fields', function () {
    actingAsRole('boss', BUYER_ALL);

    $response = $this->postJson('/api/v1/buyers', ['code' => 'bad code!', 'name' => '', 'status' => 'gone', 'country_id' => 99999, 'buyer_category_id' => 99999])->assertStatus(422);

    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['code', 'name', 'status', 'country_id', 'buyer_category_id']);
});

it('searches, filters, sorts and pages buyers', function () {
    actingAsRole('boss', BUYER_ALL);
    $spin = Buyer::where('code', 'B001')->first();
    $one = SalesPerson::where('code', 'S01')->value('id');

    $this->getJson('/api/v1/buyers?search=spinning')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'B001');
    $this->getJson("/api/v1/buyers?buyer_category_id={$spin->buyer_category_id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/buyers?sales_person_id={$one}")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/buyers?sort=-code&per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.code', 'B004')->assertJsonPath('meta.total', 4);
    $this->getJson('/api/v1/buyers?sort=password')->assertStatus(422);
    $this->getJson('/api/v1/buyers?per_page=500')->assertStatus(422);

    aBuyer(['code' => 'NOONE']);
    $this->getJson('/api/v1/buyers?assigned=no')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'NOONE');
});

it('exports buyers as CSV with the same filters', function () {
    actingAsRole('boss', BUYER_ALL);

    $csv = $this->get('/api/v1/buyers/export?search=weaving')->assertOk()->streamedContent();

    expect($csv)->toContain('code,name,category,country,status,sales_person,primary_contact,phone,email,address')->toContain('B002,"Demo Weaving Factory"')->not->toContain('B001')->toContain('Sample Salesperson');
});

it('neutralises a formula in an exported buyer', function () {
    actingAsRole('boss', BUYER_ALL);
    aBuyer(['code' => 'F1', 'name' => '=cmd|calc']);

    expect($this->get('/api/v1/buyers/export')->streamedContent())->toContain("'=cmd|calc");
});

it('manages factories through the buyer permissions', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = aBuyer();

    $id = $this->postJson("/api/v1/buyers/{$b->id}/factories", ['name' => 'Plant 1', 'address' => 'Road 1', 'contact_name' => 'Mr X', 'contact_phone' => '123'])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/factories/{$id}", ['name' => 'Plant One'])->assertOk()->assertJsonPath('data.name', 'Plant One');
    $this->getJson("/api/v1/buyers/{$b->id}/factories")->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/buyers/{$b->id}/factories", ['name' => ''])->assertStatus(422);
    $this->deleteJson("/api/v1/factories/{$id}")->assertNoContent();
    $this->getJson("/api/v1/buyers/{$b->id}/factories")->assertJsonCount(0, 'data');
});

it('keeps exactly one primary contact per buyer', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = aBuyer();
    $first = $this->postJson("/api/v1/buyers/{$b->id}/contacts", ['name' => 'Alpha', 'phone' => '1'])->assertCreated()->assertJsonPath('data.is_primary', true)->json('data.id');
    $second = $this->postJson("/api/v1/buyers/{$b->id}/contacts", ['name' => 'Beta'])->assertCreated()->assertJsonPath('data.is_primary', false)->json('data.id');

    $this->patchJson("/api/v1/contacts/{$second}", ['is_primary' => true])->assertOk()->assertJsonPath('data.is_primary', true);
    expect($b->contacts()->where('is_primary', true)->pluck('id')->all())->toBe([$second]);

    $this->patchJson("/api/v1/contacts/{$second}", ['is_primary' => false])->assertOk()->assertJsonPath('data.is_primary', true); // cannot demote itself
    $this->postJson("/api/v1/buyers/{$b->id}/contacts", ['name' => 'Gamma', 'is_primary' => true])->assertCreated();
    expect($b->contacts()->where('is_primary', true)->count())->toBe(1);

    $primary = $b->contacts()->where('is_primary', true)->first();
    $this->deleteJson("/api/v1/contacts/{$primary->id}")->assertNoContent();
    expect($b->contacts()->where('is_primary', true)->count())->toBe(1); // the next contact took over
    $this->getJson("/api/v1/buyers/{$b->id}/contacts")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.is_primary', true);
    expect($first)->toBeInt();
});

it('refuses a second primary contact at the database level', function () {
    $b = aBuyer();
    $b->contacts()->create(['name' => 'A', 'is_primary' => true]);

    $b->contacts()->create(['name' => 'B', 'is_primary' => true]);
})->throws(QueryException::class);

it('validates a contact person', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = aBuyer();

    $this->postJson("/api/v1/buyers/{$b->id}/contacts", ['name' => '', 'email' => 'nope'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['name', 'email']]]);
    $this->postJson('/api/v1/nonsense/1/contacts', ['name' => 'x'])->assertNotFound();
});

it('assigns a buyer once and refuses a second assignment', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = aBuyer();
    $one = SalesPerson::where('code', 'S01')->value('id');

    $this->postJson("/api/v1/buyers/{$b->id}/assignments", ['sales_person_id' => $one, 'reason' => 'New lead'])->assertCreated()->assertJsonPath('data.current', true);
    $this->postJson("/api/v1/buyers/{$b->id}/assignments", ['sales_person_id' => $one])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['sales_person_id']]]);
    $this->getJson("/api/v1/buyers/{$b->id}")->assertJsonPath('data.sales_person.name', 'Sample Salesperson One');
});

it('transfers a buyer and keeps the old assignment in the history', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = Buyer::where('code', 'B001')->first();
    $old = $b->currentAssignment()->first();
    $two = SalesPerson::where('code', 'S02')->value('id');
    $today = now()->toDateString();

    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $two, 'reason' => 'Territory change'])->assertCreated()->assertJsonPath('data.sales_person.name', 'Sample Salesperson Two');

    expect($old->fresh()->ended_on->toDateString())->toBe($today)
        ->and($b->assignments()->count())->toBe(2)
        ->and($b->currentAssignment()->first()->sales_person_id)->toBe($two)
        ->and($b->currentAssignment()->first()->reason)->toBe('Territory change');

    $history = $this->getJson("/api/v1/buyers/{$b->id}/assignments")->assertOk()->assertJsonCount(2, 'data');
    expect($history->json('data.0.current'))->toBeTrue()->and($history->json('data.1.current'))->toBeFalse()->and($history->json('data.1.ended_on'))->toBe($today);
    expect(AuditLog::where('auditable_type', 'BuyerAssignment')->where('event', 'updated')->exists())->toBeTrue();
});

it('keeps the whole chain when a buyer moves several times', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = Buyer::where('code', 'B001')->first();
    $first = $b->currentAssignment->sales_person_id;
    $two = SalesPerson::where('code', 'S02')->value('id');

    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $two, 'reason' => 'one'])->assertCreated();
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $first, 'reason' => 'back'])->assertCreated();

    expect($b->assignments()->count())->toBe(3)->and($b->assignments()->whereNull('ended_on')->count())->toBe(1)
        ->and($b->assignments()->orderBy('id')->pluck('sales_person_id')->all())->toBe([$first, $two, $first]);
});

it('refuses bad transfers', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = Buyer::where('code', 'B001')->first();
    $same = $b->currentAssignment->sales_person_id;
    $two = SalesPerson::where('code', 'S02')->value('id');
    $unassigned = aBuyer();

    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $two])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['reason']]]);
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $same, 'reason' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['sales_person_id']]]);
    $this->postJson("/api/v1/buyers/{$unassigned->id}/transfer", ['sales_person_id' => $two, 'reason' => 'x'])->assertStatus(422);
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => 99999, 'reason' => 'x'])->assertStatus(422);
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $two, 'reason' => 'x', 'date' => now()->addDay()->toDateString()])->assertStatus(422);
    $this->postJson("/api/v1/buyers/{$b->id}/transfer", ['sales_person_id' => $two, 'reason' => 'x', 'date' => now()->subYear()->toDateString()])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['date']]]);

    expect($b->assignments()->count())->toBe(1);
});

it('does not assign to an inactive or deleted sales person', function () {
    actingAsRole('boss', BUYER_ALL);
    $b = aBuyer();
    $off = SalesPerson::create(['code' => 'OFF', 'name' => 'Off', 'active' => false]);

    $this->postJson("/api/v1/buyers/{$b->id}/assignments", ['sales_person_id' => $off->id])->assertStatus(422);
});

it('allows only one open assignment per buyer at the database level', function () {
    $b = Buyer::where('code', 'B001')->first();

    BuyerAssignment::create(['buyer_id' => $b->id, 'sales_person_id' => SalesPerson::first()->id, 'assigned_on' => now()->toDateString()]);
})->throws(QueryException::class);

it('lists the buyers of a sales person', function () {
    actingAsRole('boss', BUYER_ALL);
    $one = SalesPerson::where('code', 'S01')->first();

    $this->getJson("/api/v1/sales-persons/{$one->id}/buyers")->assertOk()->assertJsonCount(2, 'data');
});

it('answers 404 for every party route when the parties module is switched off', function () {
    config(['licence.disabled' => ['parties']]);
    actingAsRole('boss', BUYER_ALL);
    $b = Buyer::first();

    $this->getJson('/api/v1/buyers')->assertNotFound();
    $this->getJson("/api/v1/buyers/{$b->id}/assignments")->assertNotFound();
    $this->getJson('/api/v1/principals')->assertNotFound();
    $this->getJson('/api/v1/sales-persons')->assertNotFound();
    expect(collect($this->getJson('/api/v1/me/menus')->json('data'))->pluck('title')->all())->not->toContain('Parties');
});
