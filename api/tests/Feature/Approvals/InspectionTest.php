<?php

use App\Models\Activity;
use App\Models\Buyer;
use App\Models\Inspection;
use App\Models\Quotation;
use Database\Seeders\ApprovalsModuleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const INS_ALL = ['inspections.view', 'inspections.create', 'inspections.update', 'inspections.delete'];

beforeEach(fn () => $this->seed(ApprovalsModuleSeeder::class));

function insBody(array $over = []): array
{
    $q = Quotation::query()->orderBy('id')->first();

    return $over + ['type' => 'pre_shipment', 'quotation_id' => $q->id, 'buyer_id' => $q->buyer_id, 'scheduled_on' => today()->addDays(5)->toDateString(), 'location' => 'Demo warehouse', 'inspector_name' => 'Sample Inspector',
        'lines' => [['description' => 'Sample goods', 'qty_inspected' => 100, 'qty_accepted' => 90, 'qty_rejected' => 10, 'remark' => 'Ten dented']]];
}

function insRoutes(): array
{
    $i = Inspection::first();

    return [
        ['get', '/api/v1/inspections'], ['post', '/api/v1/inspections'], ['get', "/api/v1/inspections/{$i->id}"], ['patch', "/api/v1/inspections/{$i->id}"], ['delete', "/api/v1/inspections/{$i->id}"],
        ['post', "/api/v1/inspections/{$i->id}/complete"], ['post', "/api/v1/inspections/{$i->id}/cancel"],
    ];
}

it('answers 401 anonymously and 403 without permission on every inspection route', function () {
    foreach (insRoutes() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (insRoutes() as [$method, $url]) {
        $this->json($method, $url, ['result' => 'passed'])->assertForbidden();
    }

    actingAsRole('viewer', ['inspections.view']);
    $this->postJson('/api/v1/inspections', insBody())->assertForbidden();
    $this->getJson('/api/v1/inspections')->assertOk();
});

it('plans an inspection with the next INS- number and its checklist', function () {
    actingAsRole('boss', INS_ALL);

    $i = $this->postJson('/api/v1/inspections', insBody())->assertCreated()->json('data');

    expect($i['code'])->toStartWith('INS-')->and($i['status'])->toBe('planned')->and($i['editable'])->toBeTrue()->and($i['result'])->toBeNull()
        ->and($i['lines'])->toHaveCount(1)->and($i['lines'][0]['qty_accepted'])->toBe('90.000')->and($i['quotation']['label'])->toStartWith('QT-')
        ->and(Inspection::where('code', $i['code'])->count())->toBe(1)->and(Inspection::first()->code)->not->toBe($i['code']);
});

it('validates an inspection and its checklist and names the fields', function () {
    actingAsRole('boss', INS_ALL);

    $response = $this->postJson('/api/v1/inspections', ['type' => 'x', 'buyer_id' => 99999, 'scheduled_on' => 'soon', 'quotation_id' => 99999,
        'lines' => [['description' => '', 'qty_inspected' => -1]]])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['type', 'buyer_id', 'scheduled_on', 'quotation_id', 'lines.0.description', 'lines.0.qty_inspected']);

    $this->postJson('/api/v1/inspections', insBody(['lines' => [['description' => 'Goods', 'qty_inspected' => 10, 'qty_accepted' => 8, 'qty_rejected' => 5]]]))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lines.0.qty_accepted']]]);

    $other = Buyer::skip(1)->first();
    $factory = Buyer::first()->factories()->first();
    $this->postJson('/api/v1/inspections', insBody(['buyer_id' => $other->id, 'buyer_factory_id' => $factory->id]))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['buyer_factory_id']]]);
});

it('edits a planned inspection, replacing the checklist, and locks it once completed or cancelled', function () {
    actingAsRole('boss', INS_ALL);
    $i = $this->postJson('/api/v1/inspections', insBody())->assertCreated()->json('data');

    $this->patchJson("/api/v1/inspections/{$i['id']}", ['location' => 'Another site', 'lines' => [['description' => 'A'], ['description' => 'B']]])->assertOk()
        ->assertJsonPath('data.location', 'Another site')->assertJsonCount(2, 'data.lines');
    $this->patchJson("/api/v1/inspections/{$i['id']}", ['inspector_name' => 'Someone else'])->assertOk()->assertJsonCount(2, 'data.lines'); // no `lines` sent: kept

    $this->postJson("/api/v1/inspections/{$i['id']}/complete", ['result' => 'passed'])->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.result', 'passed')
        ->assertJsonPath('data.completed_on', today()->toDateString())->assertJsonPath('data.editable', false);
    $this->patchJson("/api/v1/inspections/{$i['id']}", ['location' => 'x'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->postJson("/api/v1/inspections/{$i['id']}/complete", ['result' => 'passed'])->assertStatus(422);
    $this->postJson("/api/v1/inspections/{$i['id']}/cancel")->assertStatus(422);
    $this->deleteJson("/api/v1/inspections/{$i['id']}")->assertStatus(422);                       // a completed inspection is a record

    $other = $this->postJson('/api/v1/inspections', insBody())->assertCreated()->json('data');
    $this->postJson("/api/v1/inspections/{$other['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->deleteJson("/api/v1/inspections/{$other['id']}")->assertNoContent();
});

it('needs a result, and findings unless it passed', function () {
    actingAsRole('boss', INS_ALL);
    $i = $this->postJson('/api/v1/inspections', insBody())->assertCreated()->json('data');

    $this->postJson("/api/v1/inspections/{$i['id']}/complete", [])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['result']]]);
    $this->postJson("/api/v1/inspections/{$i['id']}/complete", ['result' => 'failed'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['findings']]]);
    $this->postJson("/api/v1/inspections/{$i['id']}/complete", ['result' => 'conditional', 'findings' => 'Relabel the drums'])->assertOk()->assertJsonPath('data.result', 'conditional');
    expect(Activity::where('subject', 'like', 'Resolve failed inspection%')->count())->toBe(0);
});

it('creates a follow-up task for the sales person when an inspection fails', function () {
    actingAsRole('boss', INS_ALL);
    $q = Quotation::query()->orderBy('id')->first();
    $i = $this->postJson('/api/v1/inspections', insBody())->assertCreated()->json('data');

    $this->postJson("/api/v1/inspections/{$i['id']}/complete", ['result' => 'failed', 'findings' => 'Ten drums leaking', 'completed_on' => today()->toDateString()])->assertOk()->assertJsonPath('data.result', 'failed');

    $task = Activity::where('subject', "Resolve failed inspection {$i['code']}")->first();
    expect($task)->not->toBeNull()->and($task->type)->toBe('task')->and($task->buyer_id)->toBe($q->buyer_id)->and($task->sales_person_id)->toBe($q->sales_person_id)
        ->and($task->due_at->toDateString())->toBe(today()->addDay()->toDateString())->and($task->notes)->toBe('Ten drums leaking');
});

it('lists, filters and sorts inspections', function () {
    actingAsRole('boss', INS_ALL);

    $this->getJson('/api/v1/inspections')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/inspections?status=done')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.result', 'passed');
    $this->getJson('/api/v1/inspections?type=incoming')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/inspections?result=passed')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/inspections?upcoming=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.location', 'Sample site A (planned)'); // site C is 15 days away
    $this->getJson('/api/v1/inspections?search=site%20C')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/inspections?sort=scheduled_on&per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/inspections?sort=findings')->assertStatus(422);
});

it('shows planned inspections in the calendar to those who may see them', function () {
    actingAsRole('boss', [...INS_ALL, 'calendar.view']);
    $from = today()->toDateString();
    $to = today()->addDays(20)->toDateString();

    $events = collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->assertOk()->json('data'))->where('kind', 'inspection');
    expect($events)->toHaveCount(2)->and($events->first()['link']['type'])->toBe('inspection');

    actingAsRole('plain', ['calendar.view']);
    expect(collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->json('data'))->where('kind', 'inspection'))->toHaveCount(0);
});

it('takes report files on an inspection, with a kind', function () {
    Storage::fake('uploads');
    actingAsRole('boss', INS_ALL);
    $i = Inspection::first();

    $this->post("/api/v1/attachments/inspection/{$i->id}", ['file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'), 'type' => 'report'], ['Accept' => 'application/json'])->assertCreated();
    $this->post("/api/v1/attachments/inspection/{$i->id}", ['file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'), 'type' => 'invoice'], ['Accept' => 'application/json'])->assertStatus(422);
    $this->getJson("/api/v1/attachments/inspection/{$i->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.kinds.report', 'Inspection report');
});

it('lets the licence switch inspections off', function () {
    actingAsRole('boss', INS_ALL);
    config(['licence.disabled' => ['approvals']]);

    $this->getJson('/api/v1/inspections')->assertNotFound();
});
