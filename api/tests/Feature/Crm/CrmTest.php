<?php

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\Item;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Menu;
use App\Models\NumberSeries;
use App\Models\SalesPerson;
use App\Models\User;
use App\Notifications\TemplateNotification;
use Database\Seeders\CrmModuleSeeder;
use Illuminate\Support\Facades\Notification;

const CRM_ALL = ['leads.view', 'leads.create', 'leads.update', 'leads.delete', 'leads.convert', 'activities.view', 'activities.create', 'activities.update', 'activities.delete', 'calendar.view', 'buyers.create'];

beforeEach(fn () => $this->seed(CrmModuleSeeder::class));

function crmUrls(): array
{
    $l = Lead::first();
    $a = Activity::first();
    $item = $l->items()->first() ?? $l->items()->create(['item_id' => Item::first()->id]);

    return [
        ['get', '/api/v1/leads'], ['post', '/api/v1/leads'], ['get', '/api/v1/leads/export'], ['get', "/api/v1/leads/{$l->id}"], ['patch', "/api/v1/leads/{$l->id}"],
        ['delete', "/api/v1/leads/{$l->id}"], ['post', "/api/v1/leads/{$l->id}/stage"], ['post', "/api/v1/leads/{$l->id}/convert"],
        ['get', "/api/v1/leads/{$l->id}/items"], ['post', "/api/v1/leads/{$l->id}/items"], ['patch', "/api/v1/lead-items/{$item->id}"], ['delete', "/api/v1/lead-items/{$item->id}"],
        ['get', '/api/v1/activities'], ['post', '/api/v1/activities'], ['get', "/api/v1/activities/{$a->id}"], ['patch', "/api/v1/activities/{$a->id}"],
        ['delete', "/api/v1/activities/{$a->id}"], ['post', "/api/v1/activities/{$a->id}/done"], ['get', '/api/v1/calendar'],
    ];
}

it('answers 401 anonymously and 403 without permission on every CRM route', function () {
    foreach (crmUrls() as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');

    foreach (crmUrls() as [$method, $url]) {
        $this->json($method, $url, ['title' => '', 'stage' => 'x'])->assertForbidden();
    }
});

it('lets a view-only user read but not write', function () {
    actingAsRole('readonly', ['leads.view', 'activities.view', 'calendar.view']);
    $l = Lead::first();

    $this->getJson('/api/v1/leads')->assertOk();
    $this->getJson('/api/v1/activities')->assertOk();
    $this->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')->assertOk();
    $this->postJson('/api/v1/leads', ['title' => 'X'])->assertForbidden();
    $this->postJson("/api/v1/leads/{$l->id}/stage", ['stage' => 'won'])->assertForbidden();
    $this->postJson('/api/v1/activities/'.Activity::first()->id.'/done')->assertForbidden();
});

it('creates a lead with the next number from its series and audits the steps', function () {
    actingAsRole('boss', CRM_ALL);

    $first = $this->postJson('/api/v1/leads', ['title' => 'New enquiry', 'source' => 'visit'])->assertCreated()->assertJsonPath('data.stage', 'new')->json('data');
    $second = $this->postJson('/api/v1/leads', ['title' => 'Another'])->assertCreated()->json('data');

    expect($first['code'])->toStartWith('LD-')->and($second['code'])->not->toBe($first['code'])
        ->and(NumberSeries::where('doc_type', 'lead')->value('next_number'))->toBe(3);

    $this->patchJson("/api/v1/leads/{$first['id']}", ['title' => 'Renamed', 'stage' => 'won', 'code' => 'HACK'])->assertOk()->assertJsonPath('data.title', 'Renamed')->assertJsonPath('data.stage', 'new')->assertJsonPath('data.code', $first['code']);
    $this->deleteJson("/api/v1/leads/{$first['id']}")->assertNoContent();

    expect(Lead::find($first['id']))->toBeNull()
        ->and(AuditLog::where(['auditable_type' => 'Lead', 'auditable_id' => (string) $first['id']])->pluck('event')->unique()->sort()->values()->all())->toBe(['created', 'deleted', 'updated']);
});

it('validates a lead and names the fields', function () {
    actingAsRole('boss', CRM_ALL);

    $response = $this->postJson('/api/v1/leads', ['title' => '', 'source' => 'smoke', 'buyer_id' => 99999, 'sales_person_id' => 99999, 'email' => 'nope', 'expected_value' => -5])->assertStatus(422);

    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['title', 'source', 'buyer_id', 'sales_person_id', 'email', 'expected_value']);
});

it('searches, filters and sorts leads and flags overdue follow-ups', function () {
    actingAsRole('boss', CRM_ALL);
    $s2 = SalesPerson::where('code', 'S02')->value('id');

    $this->getJson('/api/v1/leads?search=softener')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'LD-DEMO-4');
    $this->getJson("/api/v1/leads?sales_person_id={$s2}")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/leads?open=1')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/leads?overdue=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'LD-DEMO-2')->assertJsonPath('data.0.overdue_follow_up', true);
    $this->getJson('/api/v1/leads?sort=-code&per_page=2')->assertOk()->assertJsonPath('data.0.code', 'LD-DEMO-4')->assertJsonPath('meta.total', 4);
    $this->getJson('/api/v1/leads?sort=password')->assertStatus(422);
    $this->get('/api/v1/leads/export')->assertOk();
});

it('moves a lead between stages and asks for a reason when it is lost', function () {
    actingAsRole('boss', CRM_ALL);
    $lead = Lead::where('code', 'LD-DEMO-1')->first();

    $this->postJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'contacted'])->assertOk()->assertJsonPath('data.stage', 'contacted');
    $this->postJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'lost'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lost_reason']]]);
    $this->postJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'lost', 'lost_reason' => 'Too dear'])->assertOk()->assertJsonPath('data.lost_reason', 'Too dear')->assertJsonPath('data.closed', true);
    $this->postJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'qualified'])->assertOk()->assertJsonPath('data.lost_reason', null);
    $this->postJson("/api/v1/leads/{$lead->id}/stage", ['stage' => 'sideways'])->assertStatus(422);
});

it('keeps the items of a lead unique and editable', function () {
    actingAsRole('boss', CRM_ALL);
    $lead = Lead::where('code', 'LD-DEMO-3')->first();
    $item = Item::where('code', 'I-SPR-001')->first();

    $id = $this->postJson("/api/v1/leads/{$lead->id}/items", ['item_id' => $item->id, 'qty' => 10])->assertCreated()->assertJsonPath('data.item.code', 'I-SPR-001')->json('data.id');
    $this->postJson("/api/v1/leads/{$lead->id}/items", ['item_id' => $item->id])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['item_id']]]);
    $this->patchJson("/api/v1/lead-items/{$id}", ['qty' => 20])->assertOk()->assertJsonPath('data.qty', '20.000');
    $this->getJson("/api/v1/leads/{$lead->id}/items")->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/lead-items/{$id}")->assertNoContent();
});

it('converts a lead into a buyer once, with the contact and the sales person', function () {
    actingAsRole('boss', CRM_ALL);
    $lead = Lead::where('code', 'LD-DEMO-1')->first();

    $response = $this->postJson("/api/v1/leads/{$lead->id}/convert")->assertOk()->assertJsonPath('data.buyer.code', 'B-LDDEMO1');
    $buyer = Buyer::find($response->json('data.buyer_id'));

    expect($buyer->name)->toBe('Sample Garments Ltd')->and($buyer->status)->toBe('prospect')
        ->and($buyer->contacts()->first()->name)->toBe('Sample Purchaser')
        ->and($buyer->currentAssignment->sales_person_id)->toBe($lead->sales_person_id);

    $this->postJson("/api/v1/leads/{$lead->id}/convert")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['buyer_id']]]);

    $noName = Lead::where('code', 'LD-DEMO-3')->first();
    $this->postJson("/api/v1/leads/{$noName->id}/convert")->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['company_name']]]);
});

it('needs buyers.create as well as leads.convert to convert', function () {
    actingAsRole('converter', ['leads.view', 'leads.convert']);

    $this->postJson('/api/v1/leads/'.Lead::first()->id.'/convert')->assertForbidden();
});

it('notifies the sales person\'s user when a lead or an activity is assigned to them', function () {
    Notification::fake();
    actingAsRole('boss', CRM_ALL);
    $user = User::factory()->create();
    $person = SalesPerson::where('code', 'S01')->first();
    $person->update(['user_id' => $user->id]);

    $this->postJson('/api/v1/leads', ['title' => 'Assigned', 'sales_person_id' => $person->id])->assertCreated();
    $this->postJson('/api/v1/activities', ['type' => 'task', 'subject' => 'Do it', 'lead_id' => Lead::first()->id, 'sales_person_id' => $person->id, 'due_at' => now()->addDay()->toDateTimeString()])->assertCreated();

    Notification::assertSentToTimes($user, TemplateNotification::class, 2);
});

it('creates activities on a lead or a buyer, never on nothing', function () {
    actingAsRole('boss', CRM_ALL);
    $lead = Lead::first();
    $body = ['type' => 'call', 'subject' => 'Ring', 'due_at' => now()->addDay()->toDateTimeString()];

    $this->postJson('/api/v1/activities', $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['lead_id']]]);
    $this->postJson('/api/v1/activities', $body + ['lead_id' => $lead->id])->assertCreated()->assertJsonPath('data.state', 'open');
    $this->postJson('/api/v1/activities', ['type' => 'fax', 'subject' => '', 'due_at' => 'soon', 'buyer_id' => 99999])->assertStatus(422);

    $id = $this->postJson('/api/v1/activities', $body + ['buyer_id' => Buyer::first()->id])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/activities/{$id}", ['lead_id' => null, 'buyer_id' => null])->assertStatus(422);
    $this->deleteJson("/api/v1/activities/{$id}")->assertNoContent();
});

it('filters activities by state and by the signed-in sales person', function () {
    $user = actingAsRole('boss', CRM_ALL);

    $this->getJson('/api/v1/activities?state=overdue')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.state', 'overdue');
    $this->getJson('/api/v1/activities?state=done')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/activities?state=open')->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/v1/activities?mine=1')->assertOk()->assertJsonCount(0, 'data');

    SalesPerson::where('code', 'S02')->update(['user_id' => $user->id]);
    $this->getJson('/api/v1/activities?mine=1&state=open')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/activities?sort=-due_at')->assertOk()->assertJsonCount(5, 'data');
});

it('marks an activity done and can plan the follow-up', function () {
    actingAsRole('boss', CRM_ALL);
    $activity = Activity::where('subject', 'Send the trial price (overdue)')->first();

    $response = $this->postJson("/api/v1/activities/{$activity->id}/done", ['outcome' => 'Sent', 'follow_up_at' => now()->addDays(3)->toDateTimeString()])
        ->assertOk()->assertJsonPath('data.state', 'done')->assertJsonPath('data.outcome', 'Sent');
    $follow = Activity::find($response->json('meta.follow_up_id'));

    expect($follow->subject)->toBe('Follow up: Send the trial price (overdue)')->and($follow->lead_id)->toBe($activity->lead_id)->and($follow->done_at)->toBeNull();

    $this->postJson("/api/v1/activities/{$activity->id}/done", ['follow_up_at' => now()->subDay()->toDateTimeString()])->assertStatus(422);
});

it('serves a calendar feed of activities, lead close dates and expiries, limited by permission', function () {
    actingAsRole('boss', [...CRM_ALL, 'principals.view']);
    $from = now()->subDays(15)->toDateString();
    $to = now()->addDays(30)->toDateString();

    $events = collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}")->assertOk()->json('data'));

    expect($events->where('kind', 'activity')->count())->toBe(5)->and($events->where('kind', 'lead_close')->count())->toBe(3) // the three open demo leads; the lost one is left out
        ->and($events->where('kind', 'expiry')->count())->toBeGreaterThanOrEqual(1)
        ->and($events->pluck('date')->all())->toBe($events->pluck('date')->sort()->values()->all());

    $s1 = SalesPerson::where('code', 'S01')->value('id');
    $mine = collect($this->getJson("/api/v1/calendar?from={$from}&to={$to}&sales_person_id={$s1}")->json('data'));
    expect($mine->where('kind', 'activity')->count())->toBe(3);

    $this->getJson("/api/v1/calendar?from={$from}&to=2030-01-01")->assertStatus(422);
    $this->getJson('/api/v1/calendar?from=nope&to=nope')->assertStatus(422);
    $this->getJson('/api/v1/calendar')->assertStatus(422);
});

it('hides calendar sources the user may not view', function () {
    actingAsRole('calonly', ['calendar.view']);
    $from = now()->subDays(15)->toDateString();
    $to = now()->addDays(30)->toDateString();

    $this->getJson("/api/v1/calendar?from={$from}&to={$to}")->assertOk()->assertJsonCount(0, 'data');
});

it('seeds the CRM idempotently with its menu and number series', function () {
    $counts = fn () => [Lead::count(), Activity::count(), LeadItem::count()];
    $before = $counts();

    $this->seed(CrmModuleSeeder::class);

    expect($counts())->toBe($before)->and($before)->toBe([4, 5, 2])->and(Menu::where('path', '/pipeline')->count())->toBe(1);
});

it('lets the licence switch the CRM off', function () {
    actingAsRole('boss', CRM_ALL);
    config(['licence.disabled' => ['crm']]);

    $this->getJson('/api/v1/leads')->assertNotFound();
    $this->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')->assertNotFound();
});
