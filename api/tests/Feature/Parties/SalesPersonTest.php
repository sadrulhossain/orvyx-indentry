<?php

use App\Models\Buyer;
use App\Models\SalesPerson;
use App\Models\User;
use Database\Seeders\PartiesModuleSeeder;
use Illuminate\Database\QueryException;

const SP_ALL = ['sales_persons.view', 'sales_persons.create', 'sales_persons.update', 'sales_persons.delete', 'buyers.view'];

beforeEach(fn () => $this->seed(PartiesModuleSeeder::class));

it('requires authentication and the right permission', function () {
    $s = SalesPerson::first();
    $routes = [['get', '/api/v1/sales-persons'], ['post', '/api/v1/sales-persons'], ['get', "/api/v1/sales-persons/{$s->id}"], ['patch', "/api/v1/sales-persons/{$s->id}"],
        ['delete', "/api/v1/sales-persons/{$s->id}"], ['get', '/api/v1/sales-persons/export'], ['get', "/api/v1/sales-persons/{$s->id}/buyers"]];

    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['name' => ''])->assertForbidden();
    }
});

it('lets a view-only user read but not write', function () {
    actingAsRole('readonly', ['sales_persons.view']);
    $s = SalesPerson::first();

    $this->getJson('/api/v1/sales-persons')->assertOk()->assertJsonPath('data.0.buyers_count', 2);
    $this->postJson('/api/v1/sales-persons', [])->assertForbidden();
    $this->patchJson("/api/v1/sales-persons/{$s->id}", [])->assertForbidden();
    $this->deleteJson("/api/v1/sales-persons/{$s->id}")->assertForbidden();
    $this->getJson("/api/v1/sales-persons/{$s->id}/buyers")->assertForbidden(); // needs buyers.view as well
});

it('links a sales person to a user, once', function () {
    actingAsRole('boss', SP_ALL);
    $user = User::factory()->create();

    $id = $this->postJson('/api/v1/sales-persons', ['code' => 'S10', 'name' => 'Linked', 'user_id' => $user->id])->assertSuccessful()->assertJsonPath('data.user.email', $user->email)->json('data.id');
    $this->postJson('/api/v1/sales-persons', ['code' => 'S11', 'name' => 'Second', 'user_id' => $user->id])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['user_id']]]);
    $this->postJson('/api/v1/sales-persons', ['code' => 'S12', 'name' => 'Ghost', 'user_id' => 999999])->assertStatus(422);
    $this->patchJson("/api/v1/sales-persons/{$id}", ['user_id' => null])->assertOk()->assertJsonPath('data.user', null);
    $this->postJson('/api/v1/sales-persons', ['code' => 'S11', 'name' => 'Second', 'user_id' => $user->id])->assertSuccessful(); // freed
});

it('keeps sales person codes unique and validates input', function () {
    actingAsRole('boss', SP_ALL);

    $this->postJson('/api/v1/sales-persons', ['code' => 'S01', 'name' => 'Dup'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $response = $this->postJson('/api/v1/sales-persons', ['code' => 'bad code', 'name' => '', 'email' => 'nope'])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['code', 'name', 'email']);
});

it('refuses to delete a sales person who still has buyers, and allows it after a transfer', function () {
    actingAsRole('boss', [...SP_ALL, 'buyers.assign']);
    $one = SalesPerson::where('code', 'S01')->first();
    $two = SalesPerson::where('code', 'S02')->first();

    $this->deleteJson("/api/v1/sales-persons/{$one->id}")->assertStatus(422)->assertJsonPath('error.message', 'This sales person still has buyers. Transfer them first.');

    $movedBuyer = $one->openAssignments()->value('buyer_id');

    foreach ($one->openAssignments()->get() as $assignment) {
        $this->postJson("/api/v1/buyers/{$assignment->buyer_id}/transfer", ['sales_person_id' => $two->id, 'reason' => 'Leaving'])->assertCreated();
    }

    $this->deleteJson("/api/v1/sales-persons/{$one->id}")->assertNoContent();
    expect(SalesPerson::withTrashed()->find($one->id))->not->toBeNull()
        ->and($one->assignments()->count())->toBe(2) // the history is kept
        ->and($two->openAssignments()->count())->toBe(4);
    $this->getJson("/api/v1/buyers/{$movedBuyer}/assignments")->assertOk()->assertJsonPath('data.1.sales_person.name', 'Sample Salesperson One');
});

it('lists, filters and exports sales persons', function () {
    actingAsRole('boss', SP_ALL);
    SalesPerson::where('code', 'S02')->update(['active' => false]);

    $this->getJson('/api/v1/sales-persons?active=1')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/sales-persons?search=two')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'S02');
    $this->getJson('/api/v1/sales-persons?all=1')->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('meta');
    expect($this->get('/api/v1/sales-persons/export')->streamedContent())->toContain('code,name,user_email,phone,email,active,buyers')->toContain('S01,"Sample Salesperson One"');
});

it('shows the buyers count of one sales person', function () {
    actingAsRole('boss', SP_ALL);
    $one = SalesPerson::where('code', 'S01')->first();

    $this->getJson("/api/v1/sales-persons/{$one->id}")->assertOk()->assertJsonPath('data.buyers_count', 2);
    expect(Buyer::count())->toBe(4);
});

it('treats the sales person link to a user as one to one at the database level', function () {
    $user = User::factory()->create();
    SalesPerson::create(['code' => 'U1', 'name' => 'A', 'user_id' => $user->id]);

    SalesPerson::create(['code' => 'U2', 'name' => 'B', 'user_id' => $user->id]);
})->throws(QueryException::class);
