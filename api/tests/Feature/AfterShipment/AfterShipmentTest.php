<?php

use App\Models\Item;
use App\Models\Menu;
use App\Models\SerialRecord;
use App\Models\Shipment;
use App\Models\ShipmentBatch;
use App\Models\SpareSupply;
use App\Models\WarrantyPeriod;
use Database\Seeders\AfterShipmentModuleSeeder;

const AS_ALL = [
    'serial_records.view', 'serial_records.create', 'serial_records.update', 'serial_records.delete',
    'shipment_batches.view', 'shipment_batches.create', 'shipment_batches.update', 'shipment_batches.delete',
    'spare_supplies.view', 'spare_supplies.create', 'spare_supplies.update', 'spare_supplies.delete',
    'shipments.view', 'shipments.update',
];

beforeEach(function () {
    $this->seed(AfterShipmentModuleSeeder::class);
});

/** The first line of the sample shipment; its qty is set so serial and batch limits are easy to hit. */
function asLine(string $qty = '2.000'): int
{
    $shipment = Shipment::query()->firstOrFail();
    $shipment->forceFill(['status' => 'delivered', 'delivered_on' => today()->subMonths(2)->toDateString()])->save();
    $line = $shipment->lines()->firstOrFail();
    $line->forceFill(['qty' => $qty])->save();

    return $line->id;
}

it('refuses anonymous and permission-less callers', function () {
    foreach (['serial-records', 'shipment-batches', 'spare-supplies'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertUnauthorized();
    }

    actingAsRole('as-none', ['shipments.view']);
    foreach (['serial-records', 'shipment-batches', 'spare-supplies'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertForbidden();
        $this->postJson("/api/v1/{$path}", [])->assertForbidden();
    }
});

it('records serial numbers, one per unit, once per item', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine('2.000');

    $first = $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-001'])->assertCreated()->json('data');
    expect($first['installation_status'])->toBe('pending')->and($first['shipment_code'])->not->toBeNull();

    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-001'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['serial_number']]]);
    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-002'])->assertCreated();
    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-003'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['shipment_line_id']]]);
    $this->postJson('/api/v1/serial-records', [])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['shipment_line_id', 'serial_number']]]);

    $this->getJson('/api/v1/serial-records?search=SN-00&shipment_line_id='.$line)->assertOk()->assertJsonCount(2, 'data');
});

it('keeps records only for a shipment that is booked or later', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine();
    Shipment::query()->firstOrFail()->forceFill(['status' => 'planned'])->save();

    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-P'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['shipment_line_id']]]);
    $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B1', 'qty' => 1])->assertStatus(422);
});

it('tracks installation and works out the warranty from the installation or delivery date', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine();

    $unit = $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-W', 'warranty_months' => 12])->assertCreated()->json('data');
    expect($unit['warranty_starts_on'])->toBe(today()->subMonths(2)->toDateString())->and($unit['warranty_status'])->toBe('active');

    $this->patchJson("/api/v1/serial-records/{$unit['id']}", ['installation_status' => 'installed'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['installed_on']]]);

    $on = today()->subDays(10)->toDateString();
    $done = $this->patchJson("/api/v1/serial-records/{$unit['id']}", ['installation_status' => 'commissioned', 'installed_on' => $on, 'installed_by' => 'Sample Engineer', 'site' => 'Unit 1'])->assertOk()->json('data');
    expect($done['warranty_starts_on'])->toBe($on)->and($done['warranty_ends_on'])->toBe(today()->subDays(10)->addMonthsNoOverflow(12)->toDateString());

    $this->patchJson("/api/v1/serial-records/{$unit['id']}", ['warranty_months' => 0])->assertOk()->assertJsonPath('data.warranty_status', 'expired');
    $this->getJson('/api/v1/serial-records?warranty=expired')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/serial-records?warranty=active')->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson("/api/v1/serial-records/{$unit['id']}", ['shipment_line_id' => 1])->assertStatus(422);
});

it('takes the warranty of the item when none is given', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine();
    $period = WarrantyPeriod::query()->create(['name' => 'Test 18 months', 'months' => 18, 'active' => true]);
    Item::query()->whereKey(Shipment::query()->firstOrFail()->lines()->firstOrFail()->orderLine->item_id)->update(['warranty_period_id' => $period->id]);

    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-D'])->assertCreated()->assertJsonPath('data.warranty_months', 18);
});

it('keeps batches within the line quantity and each batch number once', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine('10.000');

    $one = $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B-1', 'qty' => '6', 'mfg_date' => '2026-01-01', 'expiry_date' => '2026-06-30'])->assertCreated()->json('data');
    expect($one['expired'])->toBeTrue();

    $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B-1', 'qty' => '1'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['batch_no']]]);
    $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B-2', 'qty' => '4.001'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['qty']]]);
    $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B-2', 'qty' => '4', 'mfg_date' => '2026-05-01', 'expiry_date' => '2026-04-01'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['expiry_date']]]);
    $this->postJson('/api/v1/shipment-batches', ['shipment_line_id' => $line, 'batch_no' => 'B-2', 'qty' => '4'])->assertCreated();

    $this->patchJson("/api/v1/shipment-batches/{$one['id']}", ['qty' => '7'])->assertStatus(422);
    $this->getJson('/api/v1/shipment-batches?expired=1')->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/shipment-batches/{$one['id']}")->assertNoContent();
    expect(ShipmentBatch::query()->count())->toBe(1);
});

it('records spares supplied for a unit and blocks deleting a unit that has spares', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine();
    $unit = $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-S'])->assertCreated()->json('data');
    $item = Item::query()->value('id');

    $this->postJson('/api/v1/spare-supplies', ['serial_record_id' => $unit['id']])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['item_id', 'qty', 'supplied_on']]]);
    $this->postJson('/api/v1/spare-supplies', ['serial_record_id' => $unit['id'], 'item_id' => $item, 'qty' => 2, 'supplied_on' => today()->addDay()->toDateString()])->assertStatus(422);

    $spare = $this->postJson('/api/v1/spare-supplies', ['serial_record_id' => $unit['id'], 'item_id' => $item, 'qty' => 2, 'supplied_on' => today()->toDateString()])->assertCreated()->assertJsonPath('data.serial_number', 'SN-S')->json('data');

    $this->deleteJson("/api/v1/serial-records/{$unit['id']}")->assertStatus(422);
    $this->deleteJson("/api/v1/spare-supplies/{$spare['id']}")->assertNoContent();
    $this->deleteJson("/api/v1/serial-records/{$unit['id']}")->assertNoContent();
    expect(SerialRecord::query()->count())->toBe(0)->and(SpareSupply::query()->count())->toBe(0);
});

it('does not let the lines of a shipment change once serial numbers or batches are recorded', function () {
    actingAsRole('as-all', AS_ALL);
    $line = asLine();
    $shipment = Shipment::query()->with('lines')->firstOrFail();
    $this->postJson('/api/v1/serial-records', ['shipment_line_id' => $line, 'serial_number' => 'SN-L'])->assertCreated();

    $lines = $shipment->lines->map(fn ($l) => ['order_line_id' => $l->order_line_id, 'qty' => (float) $l->qty])->all();
    $same = $this->patchJson("/api/v1/shipments/{$shipment->id}", ['lines' => $lines]);
    expect($same->status())->not->toBe(500);

    $changed = $lines;
    $changed[0]['qty'] = $changed[0]['qty'] + 1;
    $this->patchJson("/api/v1/shipments/{$shipment->id}", ['lines' => $changed])->assertStatus(422);
    expect(SerialRecord::query()->count())->toBe(1);
});

it('adds the menu and answers 404 when the licence module is off', function () {
    expect(Menu::query()->where('path', '/serial-records')->exists())->toBeTrue();

    actingAsRole('as-all', AS_ALL);
    config(['licence.disabled' => ['after_shipment']]);
    $this->getJson('/api/v1/serial-records')->assertNotFound();
    $this->getJson('/api/v1/shipment-batches')->assertNotFound();
});

it('seeds idempotently', function () {
    $count = Menu::query()->count();
    $this->seed(AfterShipmentModuleSeeder::class);
    expect(Menu::query()->count())->toBe($count);
});
