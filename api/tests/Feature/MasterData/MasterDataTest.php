<?php

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\ItemCategory;
use App\Models\Port;
use Database\Seeders\MasterDataModuleSeeder;

const MD_ALL = ['master_data.view', 'master_data.create', 'master_data.update', 'master_data.delete', 'currencies.view', 'currencies.create', 'currencies.update', 'currencies.delete'];

function mdLists(): array
{
    return array_map(fn ($k) => [$k], ['item_categories', 'buyer_categories', 'packing_types', 'hazard_classes', 'warranty_periods', 'units', 'currencies', 'exchange_rates', 'countries', 'ports', 'payment_terms', 'shipping_terms', 'banks', 'hs_codes']);
}

it('requires authentication on every list', function (string $list) {
    $this->getJson("/api/v1/master/{$list}")->assertUnauthorized();
    $this->postJson("/api/v1/master/{$list}", [])->assertUnauthorized();
    $this->getJson("/api/v1/master/{$list}/export")->assertUnauthorized();
    $this->postJson("/api/v1/master/{$list}/import", [])->assertUnauthorized();
})->with(mdLists());

it('forbids every action without the permission, before validating', function (string $list) {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('nobody');
    $id = config("master_data.lists.{$list}.model")::query()->value('id');

    $this->getJson("/api/v1/master/{$list}")->assertForbidden();
    $this->getJson("/api/v1/master/{$list}/{$id}")->assertForbidden();
    $this->postJson("/api/v1/master/{$list}", [])->assertForbidden();
    $this->patchJson("/api/v1/master/{$list}/{$id}", ['active' => 'bad'])->assertForbidden();
    $this->deleteJson("/api/v1/master/{$list}/{$id}")->assertForbidden();
    $this->getJson("/api/v1/master/{$list}/export")->assertForbidden();
    $this->postJson("/api/v1/master/{$list}/import", [])->assertForbidden();
})->with(mdLists());

it('lets a view-only user read but not write', function (string $list) {
    $this->seed(MasterDataModuleSeeder::class);
    $module = config("master_data.lists.{$list}.module");
    actingAsRole('viewer', ["{$module}.view"]);
    $id = config("master_data.lists.{$list}.model")::query()->value('id');

    $this->getJson("/api/v1/master/{$list}")->assertOk();
    $this->getJson("/api/v1/master/{$list}/{$id}")->assertOk();
    $this->postJson("/api/v1/master/{$list}", [])->assertForbidden();
    $this->patchJson("/api/v1/master/{$list}/{$id}", [])->assertForbidden();
    $this->deleteJson("/api/v1/master/{$list}/{$id}")->assertForbidden();
})->with(mdLists());

it('keeps the two modules apart', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('mixed', ['master_data.view']);

    $this->getJson('/api/v1/master/ports')->assertOk();
    $this->getJson('/api/v1/master/currencies')->assertForbidden();
    $this->getJson('/api/v1/master/exchange_rates')->assertForbidden();
});

it('answers 404 for an unknown list and for a switched-off module', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $this->getJson('/api/v1/master/nonsense')->assertNotFound();

    config(['licence.disabled' => ['currencies']]);
    $this->getJson('/api/v1/master/currencies')->assertNotFound();
    $this->getJson('/api/v1/master/ports')->assertOk();
});

it('creates, shows, updates and soft-deletes a record and audits each step', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);
    $country = Country::where('code', 'BD')->value('id');

    $id = $this->postJson('/api/v1/master/ports', ['code' => 'TST', 'name' => 'Test Port', 'country_id' => $country, 'mode' => 'sea'])
        ->assertSuccessful()->assertJsonPath('data.country.code', 'BD')->assertJsonPath('data.label', 'TST Test Port')->json('data.id');
    $this->getJson("/api/v1/master/ports/{$id}")->assertOk()->assertJsonPath('data.name', 'Test Port');
    $this->patchJson("/api/v1/master/ports/{$id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->deleteJson("/api/v1/master/ports/{$id}")->assertNoContent();

    expect(Port::find($id))->toBeNull()->and(Port::withTrashed()->find($id))->not->toBeNull()
        ->and(AuditLog::where(['auditable_type' => 'Port', 'auditable_id' => (string) $id])->pluck('event')->all())->toEqualCanonicalizing(['created', 'updated', 'deleted']);
    $this->getJson("/api/v1/master/ports/{$id}")->assertNotFound();
});

it('keeps codes unique among live rows and frees the code after a delete', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $this->postJson('/api/v1/master/units', ['code' => 'pc', 'name' => 'Duplicate'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $id = $this->postJson('/api/v1/master/units', ['code' => 'bag', 'name' => 'Bag'])->assertSuccessful()->json('data.id');
    $this->patchJson("/api/v1/master/units/{$id}", ['code' => 'pc'])->assertStatus(422);
    $this->patchJson("/api/v1/master/units/{$id}", ['code' => 'bag', 'name' => 'Bags'])->assertOk(); // its own code is fine

    $this->deleteJson("/api/v1/master/units/{$id}")->assertNoContent();
    $this->postJson('/api/v1/master/units', ['code' => 'bag', 'name' => 'Bag again'])->assertSuccessful();
});

it('validates input and names the fields', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $response = $this->postJson('/api/v1/master/ports', ['code' => 'bad code!', 'name' => '', 'country_id' => 99999, 'mode' => 'rail'])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['code', 'name', 'country_id', 'mode']);

    $this->postJson('/api/v1/master/currencies', ['code' => 'usd', 'name' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $this->postJson('/api/v1/master/countries', ['code' => 'BDX', 'name' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $this->postJson('/api/v1/master/hs_codes', ['code' => 'abcd', 'description' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $this->postJson('/api/v1/master/warranty_periods', ['name' => 'Long', 'months' => 500])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['months']]]);
});

it('does not accept a reference to a deleted row', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);
    $country = Country::create(['code' => 'ZZ', 'name' => 'Zedland']);
    $country->delete();

    $this->postJson('/api/v1/master/ports', ['code' => 'ZZ1', 'name' => 'P', 'country_id' => $country->id])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['country_id']]]);
});

it('refuses to delete a row that is still used', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $bd = Country::where('code', 'BD')->value('id');
    $this->deleteJson("/api/v1/master/countries/{$bd}")->assertStatus(422)->assertJsonPath('error.message', 'This record is still used by ports.');

    $mach = ItemCategory::where('code', 'MACH')->value('id');
    $this->deleteJson("/api/v1/master/item_categories/{$mach}")->assertStatus(422);

    $usd = Currency::where('code', 'USD')->value('id');
    $this->deleteJson("/api/v1/master/currencies/{$usd}")->assertStatus(422);
    expect(Country::find($bd))->not->toBeNull();
});

it('does not let a category sit under itself or its own descendant', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);
    $mach = ItemCategory::where('code', 'MACH')->value('id');
    $spin = ItemCategory::where('code', 'MACH-SPIN')->value('id');

    $this->patchJson("/api/v1/master/item_categories/{$mach}", ['parent_id' => $mach])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['parent_id']]]);
    $this->patchJson("/api/v1/master/item_categories/{$mach}", ['parent_id' => $spin])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['parent_id']]]);
    $this->patchJson("/api/v1/master/item_categories/{$spin}", ['parent_id' => null])->assertOk();
});

it('keeps one exchange rate per pair and day, and a positive rate between two currencies', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);
    $usd = Currency::where('code', 'USD')->value('id');
    $bdt = Currency::where('code', 'BDT')->value('id');
    $eur = Currency::where('code', 'EUR')->value('id');
    $body = ['rate_date' => '2026-01-05', 'from_currency_id' => $usd, 'to_currency_id' => $bdt, 'rate' => '121.5'];

    $id = $this->postJson('/api/v1/master/exchange_rates', $body)->assertSuccessful()->assertJsonPath('data.from_currency.code', 'USD')->json('data.id');
    $this->postJson('/api/v1/master/exchange_rates', $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rate_date']]]);
    $this->postJson('/api/v1/master/exchange_rates', [...$body, 'to_currency_id' => $eur])->assertSuccessful();
    $this->postJson('/api/v1/master/exchange_rates', [...$body, 'rate_date' => '2026-01-06', 'to_currency_id' => $usd])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['to_currency_id']]]);
    $this->postJson('/api/v1/master/exchange_rates', [...$body, 'rate_date' => '2026-01-07', 'rate' => '0'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rate']]]);
    $this->patchJson("/api/v1/master/exchange_rates/{$id}", ['rate' => '122'])->assertOk();

    expect(ExchangeRate::find($id)->rate)->toBe('122.00000000');
});

it('searches, filters, sorts and pages', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $this->getJson('/api/v1/master/ports?search=shang')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'CNSHA');
    $cn = Country::where('code', 'CN')->value('id');
    $this->getJson("/api/v1/master/ports?country_id={$cn}")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/master/ports?sort=-name&per_page=3')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.per_page', 3)->assertJsonPath('meta.total', 9);
    $this->getJson('/api/v1/master/ports?per_page=500')->assertStatus(422);
    $this->getJson('/api/v1/master/ports?sort=password')->assertStatus(422);
    $this->getJson('/api/v1/master/ports?all=1')->assertOk()->assertJsonCount(9, 'data')->assertJsonMissingPath('meta');

    Port::where('code', 'KRPUS')->update(['active' => false]);
    $this->getJson('/api/v1/master/ports?active=0')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/master/exchange_rates')->assertOk()->assertJsonCount(5, 'data');
});

it('treats search text literally', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', MD_ALL);

    $this->getJson('/api/v1/master/ports?search=%25')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/master/ports?search=' OR 1=1 --")->assertOk()->assertJsonCount(0, 'data');
});

it('declares every list the tests cover', function () {
    expect(array_keys(config('master_data.lists')))->toEqualCanonicalizing(array_column(mdLists(), 0));
});

it('seeds sample data once and re-seeding changes nothing', function () {
    $this->seed(MasterDataModuleSeeder::class);
    Port::where('code', 'CNSHA')->update(['name' => 'Edited by the user']);
    $counts = fn () => collect(config('master_data.lists'))->map(fn ($s) => $s['model']::count())->all();
    $before = $counts();

    $this->seed(MasterDataModuleSeeder::class);

    expect($counts())->toBe($before)->and(Port::where('code', 'CNSHA')->value('name'))->toBe('Edited by the user')
        ->and(collect($before)->every(fn ($n) => $n > 0))->toBeTrue();
});

it('converts through the API and reports a missing density as a validation error', function () {
    actingAsRole('viewer', ['master_data.view']);

    $this->postJson('/api/v1/units/convert', ['quantity' => '1000', 'from' => 'litre', 'to' => 'kg', 'density' => '1.20'])
        ->assertOk()->assertJsonPath('data.value', '1200.0000')->assertJsonPath('data.display', '1200.00')->assertJsonPath('data.overridden', false);
    $this->postJson('/api/v1/units/convert', ['quantity' => '1000', 'from' => 'litre', 'to' => 'tonne', 'density' => '1.20', 'override' => '1.1'])
        ->assertOk()->assertJsonPath('data.value', '1.1000')->assertJsonPath('data.calculated', '1.2000')->assertJsonPath('data.overridden', true);
    $this->postJson('/api/v1/units/convert', ['quantity' => '1000', 'from' => 'litre', 'to' => 'kg'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['quantity']]]);
    $this->postJson('/api/v1/units/convert', ['quantity' => '5', 'from' => 'pc', 'to' => 'kg'])->assertStatus(422);
});

it('forbids converting without master_data.view', function () {
    actingAsRole('nobody');

    $this->postJson('/api/v1/units/convert', ['quantity' => '1', 'from' => 'kg', 'to' => 'tonne'])->assertForbidden();
});
