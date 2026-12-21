<?php

use App\Models\Attachment;
use App\Models\Principal;
use App\Models\User;
use App\Support\Expiry;
use Database\Seeders\PartiesModuleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const PRINCIPAL_ALL = ['principals.view', 'principals.create', 'principals.update', 'principals.delete', 'buyers.view'];

beforeEach(function () {
    $this->seed(PartiesModuleSeeder::class);
    Storage::fake('uploads');
});

function aPrincipal(array $over = []): Principal
{
    return Principal::query()->create($over + ['code' => 'T'.random_int(1000, 9999), 'name' => 'Test Principal', 'status' => 'active', 'pi_required' => true, 'default_pi_format' => 'standard']);
}

function upload(string $name, string $content = 'x', ?string $mime = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

it('requires authentication and the right permission on every principal route', function () {
    $p = Principal::first();
    $routes = [['get', '/api/v1/principals'], ['post', '/api/v1/principals'], ['get', "/api/v1/principals/{$p->id}"], ['patch', "/api/v1/principals/{$p->id}"], ['delete', "/api/v1/principals/{$p->id}"],
        ['get', '/api/v1/principals/export'], ['get', "/api/v1/principals/{$p->id}/pi-header"], ['post', "/api/v1/principals/{$p->id}/pi-signature"], ['delete', "/api/v1/principals/{$p->id}/pi-signature"],
        ['get', "/api/v1/principals/{$p->id}/contacts"], ['post', "/api/v1/principals/{$p->id}/contacts"], ['get', '/api/v1/party-expiries']];

    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    actingAsRole('nobody');
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['name' => '', 'code' => ''])->assertForbidden();
    }
});

it('lets a view-only user read but not write', function () {
    actingAsRole('readonly', ['principals.view']);
    $p = Principal::first();

    $this->getJson('/api/v1/principals')->assertOk();
    $this->getJson("/api/v1/principals/{$p->id}")->assertOk();
    $this->postJson('/api/v1/principals', [])->assertForbidden();
    $this->patchJson("/api/v1/principals/{$p->id}", [])->assertForbidden();
    $this->deleteJson("/api/v1/principals/{$p->id}")->assertForbidden();
    $this->postJson("/api/v1/principals/{$p->id}/contacts", ['name' => 'X'])->assertForbidden();
});

it('creates, updates and soft-deletes a principal, with a unique code', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $body = ['code' => 'PNEW', 'name' => 'New Principal', 'status' => 'active', 'pi_required' => false, 'default_pi_format' => 'compact', 'rating' => 3];

    $id = $this->postJson('/api/v1/principals', $body)->assertSuccessful()->assertJsonPath('data.pi_required', false)->assertJsonPath('data.default_pi_format', 'compact')->json('data.id');
    $this->postJson('/api/v1/principals', $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);
    $this->patchJson("/api/v1/principals/{$id}", ['rating' => 5, 'pi_required' => true])->assertOk()->assertJsonPath('data.rating', 5);
    $this->deleteJson("/api/v1/principals/{$id}")->assertNoContent();

    expect(Principal::withTrashed()->find($id))->not->toBeNull();
    $this->postJson('/api/v1/principals', $body)->assertSuccessful();
});

it('validates a principal', function () {
    actingAsRole('boss', PRINCIPAL_ALL);

    $response = $this->postJson('/api/v1/principals', ['code' => 'bad code', 'name' => '', 'status' => 'gone', 'rating' => 9, 'pi_required' => 'maybe', 'default_pi_format' => 'fancy', 'bb_permission_number' => 'BB1'])->assertStatus(422);

    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['code', 'name', 'status', 'rating', 'pi_required', 'default_pi_format', 'bb_permission_expires_on']);
});

it('refuses a rating outside 1 to 5 at the database level', function () {
    aPrincipal(['rating' => 6]);
})->throws(QueryException::class);

it('warns before the Bangladesh Bank permission expires', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $soon = aPrincipal(['code' => 'EXP1', 'bb_permission_number' => 'BB/1', 'bb_permission_expires_on' => now()->addDays(10)->toDateString()]);
    $past = aPrincipal(['code' => 'EXP2', 'bb_permission_number' => 'BB/2', 'bb_permission_expires_on' => now()->subDay()->toDateString()]);
    $later = aPrincipal(['code' => 'EXP3', 'bb_permission_number' => 'BB/3', 'bb_permission_expires_on' => now()->addDays(300)->toDateString()]);

    $this->getJson("/api/v1/principals/{$soon->id}")->assertJsonPath('data.bb_permission_expiry', 'expiring');
    $this->getJson("/api/v1/principals/{$past->id}")->assertJsonPath('data.bb_permission_expiry', 'expired');
    $this->getJson("/api/v1/principals/{$later->id}")->assertJsonPath('data.bb_permission_expiry', null);

    $items = collect($this->getJson('/api/v1/party-expiries')->assertOk()->json('data'))->where('kind', 'bb_permission');
    expect($items->pluck('party_name')->all())->toContain('Test Principal')->and($items->pluck('status')->unique()->sort()->values()->all())->toBe(['expired', 'expiring'])
        ->and($items->pluck('expires_on')->all())->toBe($items->pluck('expires_on')->sort()->values()->all());
});

it('computes expiry status around the window edges', function () {
    $today = now()->setDate(2026, 6, 1);

    expect(Expiry::status(null))->toBeNull()
        ->and(Expiry::status($today->copy()->subDay(), $today))->toBe('expired')
        ->and(Expiry::status($today->copy(), $today))->toBe('expiring')
        ->and(Expiry::status($today->copy()->addDays(60), $today))->toBe('expiring')
        ->and(Expiry::status($today->copy()->addDays(61), $today))->toBeNull();
});

it('uses the configured warning window', function () {
    config(['parties.expiry_warning_days' => 5]);
    $today = now();

    expect(Expiry::status($today->copy()->addDays(5), $today))->toBe('expiring')->and(Expiry::status($today->copy()->addDays(6), $today))->toBeNull();
});

it('takes a file with a kind and an expiry date and lists expiring files', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $p = Principal::first();
    $url = "/api/v1/attachments/principal/{$p->id}";
    $headers = ['Accept' => 'application/json'];

    $id = $this->post($url, ['file' => upload('cert.pdf'), 'type' => 'certificate', 'expires_on' => now()->addDays(30)->toDateString()], $headers)
        ->assertCreated()->assertJsonPath('data.type', 'certificate')->assertJsonPath('data.expiry', 'expiring')->json('data.id');

    $this->getJson($url)->assertOk()->assertJsonPath('data.0.type', 'certificate')->assertJsonPath('meta.kinds.bb_permission', 'Bangladesh Bank permission copy');
    expect(collect($this->getJson('/api/v1/party-expiries')->json('data'))->where('kind', 'file')->pluck('label')->all())->toBe(['cert.pdf']);
    $this->get("/api/v1/attachments/{$id}")->assertOk()->assertDownload('cert.pdf');
});

it('limits party files by kind, type and size', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $p = Principal::first();
    $url = "/api/v1/attachments/principal/{$p->id}";
    $headers = ['Accept' => 'application/json'];

    $this->post($url, ['file' => upload('a.pdf')], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['type']]]);
    $this->post($url, ['file' => upload('a.pdf'), 'type' => 'secret_plans'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['type']]]);
    $this->post($url, ['file' => upload('a.exe', 'MZ'), 'type' => 'certificate'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
    $this->post($url, ['file' => upload('a.txt', 'plain text'), 'type' => 'certificate'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
    $this->post($url, ['file' => upload('a.pdf.php', '<?php'), 'type' => 'certificate'], $headers)->assertStatus(422);
    $this->post($url, ['file' => UploadedFile::fake()->create('big.pdf', config('uploads.max_mb') * 1024 + 1, 'application/pdf'), 'type' => 'certificate'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
    $this->post($url, ['file' => upload('a.pdf'), 'type' => 'certificate', 'expires_on' => '31/12/2026'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['expires_on']]]);

    expect(Attachment::count())->toBe(0);
});

it('does not accept a kind or expiry on a type that has none', function () {
    actingAsRole('boss', ['users.view', 'users.update']);
    $target = User::factory()->create();

    $this->post("/api/v1/attachments/user/{$target->id}", ['file' => upload('n.txt', 'hi'), 'type' => 'certificate'], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post("/api/v1/attachments/user/{$target->id}", ['file' => upload('n.txt', 'hi')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.type', null);
});

it('serves party files only through an authorised download, from a private path', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $p = Principal::first();
    $id = $this->post("/api/v1/attachments/principal/{$p->id}", ['file' => upload('permit.pdf'), 'type' => 'bb_permission'], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    expect(Attachment::find($id)->path)->toMatch('#^private/attachments/[a-z0-9]{40}\.pdf$#');

    actingAsRole('outsider');
    $this->getJson("/api/v1/attachments/{$id}")->assertForbidden();
    $this->deleteJson("/api/v1/attachments/{$id}")->assertForbidden();
    $this->postJson("/api/v1/attachments/principal/{$p->id}", [])->assertForbidden();
});

it('stores the PI header and signature images privately and serves them through the API', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $p = Principal::first();
    $png = UploadedFile::fake()->image('header.png', 600, 200);

    $this->post("/api/v1/principals/{$p->id}/pi-header", ['image' => $png], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.pi_header_set', true)->assertJsonPath('data.pi_signature_set', false);
    $this->post("/api/v1/principals/{$p->id}/pi-signature", ['image' => UploadedFile::fake()->image('sign.jpg', 300, 100)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.pi_signature_set', true);

    $path = $p->fresh()->pi_header_image;
    expect($path)->toMatch('#^private/principal-images/[a-z0-9]{40}\.png$#');
    Storage::disk('uploads')->assertExists($path);
    $this->get("/api/v1/principals/{$p->id}/pi-header")->assertOk();

    $this->post("/api/v1/principals/{$p->id}/pi-header", ['image' => UploadedFile::fake()->image('new.png', 100, 100)], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('uploads')->assertMissing($path); // replaced, the old file is gone

    $this->deleteJson("/api/v1/principals/{$p->id}/pi-header")->assertOk()->assertJsonPath('data.pi_header_set', false);
    $this->get("/api/v1/principals/{$p->id}/pi-header")->assertNotFound();
});

it('rejects a bad PI image and an unknown image name', function () {
    actingAsRole('boss', PRINCIPAL_ALL);
    $p = Principal::first();

    $this->post("/api/v1/principals/{$p->id}/pi-header", ['image' => upload('x.pdf', '%PDF')], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post("/api/v1/principals/{$p->id}/pi-header", ['image' => UploadedFile::fake()->image('huge.png', 7000, 100)], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post("/api/v1/principals/{$p->id}/pi-header", [], ['Accept' => 'application/json'])->assertStatus(422);
    $this->get("/api/v1/principals/{$p->id}/stamp")->assertNotFound();
    expect($p->fresh()->pi_header_image)->toBeNull();
});

it('lets only a user who may update principals change the PI images', function () {
    actingAsRole('readonly', ['principals.view']);
    $p = Principal::first();

    $this->post("/api/v1/principals/{$p->id}/pi-header", ['image' => UploadedFile::fake()->image('h.png')], ['Accept' => 'application/json'])->assertForbidden();
    $this->deleteJson("/api/v1/principals/{$p->id}/pi-header")->assertForbidden();
    $this->get("/api/v1/principals/{$p->id}/pi-header")->assertNotFound(); // may view, but nothing is uploaded
});

it('exports principals as CSV with the same filters', function () {
    actingAsRole('boss', PRINCIPAL_ALL);

    $csv = $this->get('/api/v1/principals/export?search=weaving')->assertOk()->streamedContent();

    expect($csv)->toContain('code,name,country,status,rating,pi_required,default_pi_format,bb_permission_number')->toContain('P002')->not->toContain('P001');
});

it('filters principals', function () {
    actingAsRole('boss', PRINCIPAL_ALL);

    $this->getJson('/api/v1/principals?pi_required=1')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/principals?pi_required=0')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/principals?sort=-rating')->assertOk()->assertJsonPath('data.0.rating', 5);
});
