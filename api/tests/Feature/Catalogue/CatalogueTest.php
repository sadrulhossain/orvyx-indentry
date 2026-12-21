<?php

use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Item;
use App\Models\ItemTemplate;
use App\Models\Menu;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Principal;
use Database\Seeders\CatalogueModuleSeeder;
use Illuminate\Http\UploadedFile;

const CAT_ALL = [
    'item_templates.view', 'item_templates.create', 'item_templates.update', 'item_templates.delete',
    'items.view', 'items.create', 'items.update', 'items.delete',
    'price_lists.view', 'price_lists.create', 'price_lists.update', 'price_lists.delete',
];

beforeEach(fn () => $this->seed(CatalogueModuleSeeder::class));

function catUrls(): array
{
    $t = ItemTemplate::first();
    $i = Item::first();
    $p = PriceList::first();
    $a = $t->attributeFields()->first();
    $l = $p->lines()->first();

    return [
        ['get', '/api/v1/item-templates'], ['post', '/api/v1/item-templates'], ['get', "/api/v1/item-templates/{$t->id}"], ['patch', "/api/v1/item-templates/{$t->id}"],
        ['delete', "/api/v1/item-templates/{$t->id}"], ['get', "/api/v1/item-templates/{$t->id}/attributes"], ['post', "/api/v1/item-templates/{$t->id}/attributes"],
        ['patch', "/api/v1/template-attributes/{$a->id}"], ['delete', "/api/v1/template-attributes/{$a->id}"],
        ['get', '/api/v1/items'], ['post', '/api/v1/items'], ['get', '/api/v1/items/export'], ['get', "/api/v1/items/{$i->id}"], ['patch', "/api/v1/items/{$i->id}"],
        ['delete', "/api/v1/items/{$i->id}"], ['put', "/api/v1/items/{$i->id}/specs"], ['get', "/api/v1/items/{$i->id}/prices"],
        ['get', '/api/v1/price-lists'], ['post', '/api/v1/price-lists'], ['get', "/api/v1/price-lists/{$p->id}"], ['patch', "/api/v1/price-lists/{$p->id}"],
        ['delete', "/api/v1/price-lists/{$p->id}"], ['post', "/api/v1/price-lists/{$p->id}/activate"], ['post', "/api/v1/price-lists/{$p->id}/archive"],
        ['post', "/api/v1/price-lists/{$p->id}/duplicate"], ['get', "/api/v1/price-lists/{$p->id}/lines"], ['post', "/api/v1/price-lists/{$p->id}/lines"],
        ['get', "/api/v1/price-lists/{$p->id}/lines/export"], ['post', "/api/v1/price-lists/{$p->id}/lines/import"],
        ['patch', "/api/v1/price-list-lines/{$l->id}"], ['delete', "/api/v1/price-list-lines/{$l->id}"],
    ];
}

function aDraftList(array $over = []): PriceList
{
    return PriceList::query()->create($over + [
        'code' => 'D'.random_int(1000, 9999), 'name' => 'Draft', 'type' => 'sales', 'currency_id' => Currency::where('code', 'USD')->value('id'),
        'valid_from' => '2026-01-01', 'status' => 'draft',
    ]);
}

it('answers 401 anonymously and 403 without permission on every catalogue route', function () {
    foreach (catUrls() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (catUrls() as [$method, $url]) {
        $this->json($method, $url, ['name' => '', 'code' => ''])->assertForbidden();
    }
});

it('lets a view-only user read but not write', function () {
    actingAsRole('readonly', ['items.view', 'item_templates.view', 'price_lists.view']);
    $i = Item::first();
    $p = PriceList::first();

    $this->getJson('/api/v1/items')->assertOk();
    $this->getJson("/api/v1/items/{$i->id}/prices")->assertOk();
    $this->getJson("/api/v1/price-lists/{$p->id}/lines")->assertOk();
    $this->postJson('/api/v1/items', ['code' => 'X', 'name' => 'X'])->assertForbidden();
    $this->putJson("/api/v1/items/{$i->id}/specs", ['specs' => []])->assertForbidden();
    $this->postJson("/api/v1/price-lists/{$p->id}/activate")->assertForbidden();
});

it('creates, updates and soft-deletes an item and audits it', function () {
    actingAsRole('boss', CAT_ALL);

    $id = $this->postJson('/api/v1/items', ['code' => 'NEW-1', 'name' => 'New item', 'hs_code' => '8445.10'])->assertSuccessful()->assertJsonPath('data.specs', [])->json('data.id');
    $this->patchJson("/api/v1/items/{$id}", ['name' => 'Renamed', 'active' => false])->assertOk()->assertJsonPath('data.active', false);
    $this->deleteJson("/api/v1/items/{$id}")->assertNoContent();

    expect(Item::find($id))->toBeNull()
        ->and(AuditLog::where(['auditable_type' => 'Item', 'auditable_id' => (string) $id])->pluck('event')->unique()->sort()->values()->all())->toBe(['created', 'deleted', 'updated']);
});

it('validates an item and names the fields', function () {
    actingAsRole('boss', CAT_ALL);

    $response = $this->postJson('/api/v1/items', ['code' => 'bad code!', 'name' => '', 'principal_id' => 99999, 'item_template_id' => 99999, 'hs_code' => 'abc'])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['code', 'name', 'principal_id', 'item_template_id', 'hs_code']);

    $this->postJson('/api/v1/items', ['code' => 'I-SP-100', 'name' => 'Dup'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
});

it('searches, filters and sorts items', function () {
    actingAsRole('boss', CAT_ALL);
    $principal = Item::where('code', 'I-CH-001')->value('principal_id');

    $this->getJson('/api/v1/items?search=roller')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'I-SPR-001');
    $this->getJson("/api/v1/items?principal_id={$principal}")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/items?sort=-code&per_page=2')->assertOk()->assertJsonPath('data.0.code', 'I-SPR-002')->assertJsonPath('meta.total', 6);
    $this->getJson('/api/v1/items?sort=secret')->assertStatus(422);
    $this->get('/api/v1/items/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

it('checks an item\'s spec values against its template', function () {
    actingAsRole('boss', CAT_ALL);
    $item = Item::where('code', 'I-SP-100')->first();

    $this->putJson("/api/v1/items/{$item->id}/specs", ['specs' => ['spindles' => 1000, 'drive' => 'Belt', 'auto_doffing' => false, 'power_kw' => '55.5']])->assertOk()
        ->assertJsonPath('data.specs.spindles', 1000)->assertJsonPath('data.specs.power_kw', 55.5);

    $bad = $this->putJson("/api/v1/items/{$item->id}/specs", ['specs' => ['drive' => 'Chain', 'colour' => 'red', 'auto_doffing' => 'yes']])->assertStatus(422);
    expect(array_keys($bad->json('error.details')))->toEqualCanonicalizing(['specs.spindles', 'specs.drive', 'specs.colour', 'specs.auto_doffing']);

    $free = Item::create(['code' => 'F1', 'name' => 'No template']);
    $this->putJson("/api/v1/items/{$free->id}/specs", ['specs' => ['x' => 1]])->assertStatus(422);
});

it('clears spec values when an item changes its template', function () {
    actingAsRole('boss', CAT_ALL);
    $item = Item::where('code', 'I-SP-100')->first();
    $other = ItemTemplate::where('code', 'T-SPARE')->value('id');

    expect($item->specs)->not->toBeEmpty();
    $this->patchJson("/api/v1/items/{$item->id}", ['item_template_id' => $other])->assertOk()->assertJsonPath('data.specs', []);
});

it('manages the spec fields of a template and refuses to delete a template that items use', function () {
    actingAsRole('boss', CAT_ALL);
    $t = ItemTemplate::where('code', 'T-SPARE')->first();

    $id = $this->postJson("/api/v1/item-templates/{$t->id}/attributes", ['key' => 'weight', 'label' => 'Weight', 'type' => 'number', 'required' => true])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/item-templates/{$t->id}/attributes", ['key' => 'weight', 'label' => 'Again', 'type' => 'number'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['key']]]);
    $this->postJson("/api/v1/item-templates/{$t->id}/attributes", ['key' => 'grade', 'label' => 'Grade', 'type' => 'select', 'options' => ['A']])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['options']]]);
    $this->postJson("/api/v1/item-templates/{$t->id}/attributes", ['key' => 'Bad Key', 'label' => 'X', 'type' => 'matrix'])->assertStatus(422);
    $this->patchJson("/api/v1/template-attributes/{$id}", ['label' => 'Net weight'])->assertOk()->assertJsonPath('data.label', 'Net weight');
    $this->getJson("/api/v1/item-templates/{$t->id}/attributes")->assertOk()->assertJsonCount(3, 'data');
    $this->deleteJson("/api/v1/template-attributes/{$id}")->assertNoContent();

    $this->deleteJson("/api/v1/item-templates/{$t->id}")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['template']]]);
    $empty = $this->postJson('/api/v1/item-templates', ['code' => 'T-NEW', 'name' => 'Empty'])->assertSuccessful()->json('data.id');
    $this->deleteJson("/api/v1/item-templates/{$empty}")->assertNoContent();
});

it('requires a principal on purchase lists and none on sales lists', function () {
    actingAsRole('boss', CAT_ALL);
    $usd = Currency::where('code', 'USD')->value('id');
    $body = ['code' => 'PL-X', 'name' => 'X', 'currency_id' => $usd, 'valid_from' => '2026-01-01'];

    $this->postJson('/api/v1/price-lists', $body + ['type' => 'purchase'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['principal_id']]]);
    $this->postJson('/api/v1/price-lists', $body + ['type' => 'sales', 'principal_id' => Principal::first()->id])->assertStatus(422);
    $this->postJson('/api/v1/price-lists', $body + ['type' => 'sales', 'valid_to' => '2025-12-31'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['valid_to']]]);
    $this->postJson('/api/v1/price-lists', $body + ['type' => 'sales'])->assertCreated()->assertJsonPath('data.status', 'draft');
});

it('edits lines only while a list is a draft, with one price per item and quantity', function () {
    actingAsRole('boss', CAT_ALL);
    $list = aDraftList();
    $item = Item::where('code', 'I-CH-001')->first();

    $line = $this->postJson("/api/v1/price-lists/{$list->id}/lines", ['item_id' => $item->id, 'unit_price' => '12.5'])->assertCreated()->assertJsonPath('data.min_qty', '1.000')->json('data.id');
    $this->postJson("/api/v1/price-lists/{$list->id}/lines", ['item_id' => $item->id, 'unit_price' => 11])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['min_qty']]]);
    $this->postJson("/api/v1/price-lists/{$list->id}/lines", ['item_id' => $item->id, 'unit_price' => 11, 'min_qty' => 500])->assertCreated();
    $this->postJson("/api/v1/price-lists/{$list->id}/lines", ['item_id' => $item->id, 'unit_price' => -1])->assertStatus(422);
    $this->patchJson("/api/v1/price-list-lines/{$line}", ['unit_price' => '13'])->assertOk()->assertJsonPath('data.unit_price', '13.0000');

    $this->postJson("/api/v1/price-lists/{$list->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    $this->postJson("/api/v1/price-lists/{$list->id}/lines", ['item_id' => $item->id, 'unit_price' => 9, 'min_qty' => 9])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->patchJson("/api/v1/price-list-lines/{$line}", ['unit_price' => 1])->assertStatus(422);
    $this->deleteJson("/api/v1/price-list-lines/{$line}")->assertStatus(422);
    $this->patchJson("/api/v1/price-lists/{$list->id}", ['name' => 'Changed'])->assertStatus(422);
    $this->deleteJson("/api/v1/price-lists/{$list->id}")->assertStatus(422);
});

it('refuses to activate an empty list or one that overlaps an active list', function () {
    actingAsRole('boss', CAT_ALL);
    $empty = aDraftList(['code' => 'E1']);
    $this->postJson("/api/v1/price-lists/{$empty->id}/activate")->assertStatus(422);

    $seeded = PriceList::where('code', 'PL-P003-USD')->first(); // active this year, USD, purchase, P003
    $copy = $this->postJson("/api/v1/price-lists/{$seeded->id}/duplicate")->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.lines_count', 3)->json('data');
    expect($copy['code'])->toBe('PL-P003-USD-2');

    $this->postJson("/api/v1/price-lists/{$copy['id']}/activate")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);

    $this->postJson("/api/v1/price-lists/{$seeded->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
    $this->postJson("/api/v1/price-lists/{$seeded->id}/archive")->assertStatus(422);
    $this->postJson("/api/v1/price-lists/{$copy['id']}/activate")->assertOk()->assertJsonPath('data.status', 'active');
});

it('shows the current prices of an item and hides archived or expired lists', function () {
    actingAsRole('boss', CAT_ALL);
    $item = Item::where('code', 'I-CH-001')->first();

    $this->getJson("/api/v1/items/{$item->id}/prices")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.price_list.code', 'PL-P003-USD')->assertJsonPath('data.0.unit_price', '2.8000');

    PriceList::where('code', 'PL-P003-USD')->update(['valid_to' => now()->subDay()->toDateString()]);
    $this->getJson("/api/v1/items/{$item->id}/prices")->assertOk()->assertJsonCount(0, 'data');
});

it('imports price lines from CSV all or nothing, and exports them', function () {
    actingAsRole('boss', CAT_ALL);
    $list = aDraftList();
    $csv = fn (string $body) => UploadedFile::fake()->createWithContent('lines.csv', $body);

    $this->post("/api/v1/price-lists/{$list->id}/lines/import", ['file' => $csv("item_code,min_qty,unit_price,lead_time_days,notes\nI-CH-001,,2.5,14,\nI-CH-001,100,2.2,14,bulk\nNOPE,1,1,,\n")], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('data.imported', 0)->assertJsonPath('data.errors.0.line', 4);
    expect($list->lines()->count())->toBe(0);

    $this->post("/api/v1/price-lists/{$list->id}/lines/import", ['file' => $csv("item_code,min_qty,unit_price,lead_time_days,notes\nI-CH-001,,2.5,14,\nI-CH-001,100,2.2,14,bulk\n")], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.imported', 2);
    $this->post("/api/v1/price-lists/{$list->id}/lines/import", ['file' => $csv("item_code,min_qty,unit_price,lead_time_days,notes\nI-CH-001,,3,,\n")], ['Accept' => 'application/json'])->assertOk();
    expect($list->lines()->count())->toBe(2)->and((float) $list->lines()->orderBy('min_qty')->first()->unit_price)->toBe(3.0);

    $this->get("/api/v1/price-lists/{$list->id}/lines/export")->assertOk();
});

it('refuses a price list import on a list that is not a draft', function () {
    actingAsRole('boss', CAT_ALL);
    $active = PriceList::where('code', 'PL-P003-USD')->first();

    $this->post("/api/v1/price-lists/{$active->id}/lines/import", ['file' => UploadedFile::fake()->createWithContent('l.csv', "item_code,unit_price\nI-CH-001,1\n")], ['Accept' => 'application/json'])->assertStatus(422);
});

it('seeds the catalogue idempotently and adds its menu', function () {
    $counts = fn () => [ItemTemplate::count(), Item::count(), PriceList::count(), PriceListItem::count()];
    $before = $counts();

    $this->seed(CatalogueModuleSeeder::class);

    expect($counts())->toBe($before)->and($before)->toBe([3, 6, 1, 3])
        ->and(Menu::where('path', '/price-lists')->count())->toBe(1);
});

it('lets the licence switch the catalogue off', function () {
    actingAsRole('boss', CAT_ALL);
    config(['licence.disabled' => ['items']]);

    $this->getJson('/api/v1/items')->assertNotFound();
    $this->getJson('/api/v1/price-lists')->assertNotFound();
});
