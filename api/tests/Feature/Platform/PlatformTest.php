<?php

use App\Models\Attachment;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\TemplateNotification;
use App\Support\Csv;
use App\Support\Notify;
use Database\Seeders\NotificationsModuleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

function csvFile(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('users.csv', $content);
}

it('searches, sorts and filters the user list, and refuses other sort columns', function () {
    actingAsRole('viewer', ['users.view']);
    User::factory()->create(['name' => 'Zara', 'email' => 'zara@example.test']);
    User::factory()->create(['name' => 'Abir', 'email' => 'abir@example.test', 'suspended_at' => now()]);

    $this->getJson('/api/v1/users?search=ZAR')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Zara');
    $this->getJson('/api/v1/users?search=%25')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/users?sort=-name')->assertOk()->assertJsonPath('data.0.name', 'Zara');
    $this->getJson('/api/v1/users?status=suspended')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Abir');
    $this->getJson('/api/v1/users?per_page=1')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/users?sort=password')->assertUnprocessable();
    $this->getJson('/api/v1/users?per_page=1000')->assertUnprocessable();
});

it('exports the filtered list as CSV without runnable formulas', function () {
    $this->get('/api/v1/users/export', ['Accept' => 'application/json'])->assertUnauthorized();
    actingAsRole('viewer', ['users.view']);
    User::factory()->create(['name' => '=HYPERLINK("x")', 'email' => 'bad@example.test']);

    $csv = $this->get('/api/v1/users/export?search=bad')->assertOk()->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBFname,email,status,roles")
        ->toContain("\"'=HYPERLINK(\"\"x\"\")\",bad@example.test,active,")
        ->and(Csv::safe('-12.5'))->toBe('-12.5');
});

it('imports users all or nothing and reports each bad line', function () {
    actingAsRole('viewer', ['users.view']);
    $this->postJson('/api/v1/users/import')->assertForbidden();

    actingAsRole('importer', ['users.create']);
    $bad = "name,email,password\nA,a@example.test,a-long-password-1\n,not-an-email,short\nC,a@example.test,a-long-password-1\n";

    $errors = $this->post('/api/v1/users/import', ['file' => csvFile($bad)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonPath('data.imported', 0)->json('data.errors');

    expect(collect($errors)->map(fn ($e) => $e['line'].':'.$e['column'])->all())->toBe(['3:name', '3:email', '3:password', '4:email'])
        ->and(User::where('email', 'a@example.test')->exists())->toBeFalse();

    $good = "\xEF\xBB\xBFEmail,Name,Password\na@example.test,A,a-long-password-1\n\n";
    $this->post('/api/v1/users/import', ['file' => csvFile($good)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.imported', 1);
    expect(User::where('email', 'a@example.test')->exists())->toBeTrue();

    $this->post('/api/v1/users/import', ['file' => csvFile("name\nA\n")], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['file']]]);
});

it('keeps files on a record private to those who may view or change it', function () {
    Storage::fake('uploads');
    $target = User::factory()->create();
    $url = "/api/v1/attachments/user/{$target->id}";
    $json = ['Accept' => 'application/json'];

    $this->getJson($url)->assertUnauthorized();
    actingAsRole('nobody');
    $this->getJson($url)->assertForbidden();

    actingAsRole('editor', ['users.view', 'users.update']);
    $id = $this->post($url, ['file' => UploadedFile::fake()->createWithContent('note.txt', 'hello')], $json)
        ->assertCreated()->assertJsonPath('data.name', 'note.txt')->json('data.id');
    $path = Attachment::findOrFail($id)->path;
    expect($path)->toMatch('#^private/attachments/[a-z0-9]{40}\.txt$#');

    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    $this->get("/api/v1/attachments/{$id}")->assertOk()->assertDownload('note.txt');

    actingAsRole('reader', ['users.view']);
    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('x.txt', 'x')], $json)->assertForbidden();
    $this->deleteJson("/api/v1/attachments/{$id}")->assertForbidden();

    actingAsRole('nobody');
    $this->getJson("/api/v1/attachments/{$id}")->assertForbidden();

    actingAsRole('editor', ['users.view', 'users.update']);
    $this->deleteJson("/api/v1/attachments/{$id}")->assertNoContent();
    Storage::disk('uploads')->assertMissing($path);
});

it('refuses file types outside the allowlist, disguised content and unknown record types', function () {
    Storage::fake('uploads');
    actingAsRole('editor', ['users.view', 'users.update']);
    $target = User::factory()->create();
    $url = "/api/v1/attachments/user/{$target->id}";
    $json = ['Accept' => 'application/json'];

    foreach (['run.php' => '<?php echo 1;', 'page.html' => '<html></html>'] as $name => $content) {
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent($name, $content)], $json)->assertUnprocessable();
    }

    // A real file on disk: the fake one takes its type from the name, not the content.
    $path = tempnam(sys_get_temp_dir(), 'att');
    file_put_contents($path, '<?php echo 1;');
    $disguised = new UploadedFile($path, 'invoice.pdf', 'application/pdf', null, true);
    $this->post($url, ['file' => $disguised], $json)->assertUnprocessable();

    $this->getJson("/api/v1/attachments/role/{$target->id}")->assertNotFound();
    expect(Attachment::count())->toBe(0);
});

it('removes a record\'s files when the record is deleted', function () {
    Storage::fake('uploads');
    actingAsRole('boss', ['users.view', 'users.update', 'users.delete']);
    $target = User::factory()->create();
    $this->post("/api/v1/attachments/user/{$target->id}", ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')], ['Accept' => 'application/json'])->assertCreated();

    $this->deleteJson("/api/v1/users/{$target->id}")->assertNoContent();

    expect(Attachment::count())->toBe(0)->and(Storage::disk('uploads')->allFiles())->toBe([]);
});

it('sends a template with its edited wording and channels', function () {
    Notification::fake();
    $this->seed(NotificationsModuleSeeder::class);
    $user = User::factory()->create();
    NotificationTemplate::where('key', 'account.password_changed')->update(['subject' => 'Hi {name}', 'email' => false]);

    Notify::send([$user], 'account.password_changed', ['name' => 'Rafi']);

    Notification::assertSentTo($user, TemplateNotification::class, fn (TemplateNotification $n) => $n->subject === 'Hi Rafi' && $n->channels === ['database']);

    $this->seed(NotificationsModuleSeeder::class);
    expect(NotificationTemplate::where('key', 'account.password_changed')->value('subject'))->toBe('Hi {name}');
});

it('tells a user when someone else changes their password, and keeps notifications per account', function () {
    actingAsRole('boss', ['users.view', 'users.update']);
    $target = User::factory()->create(['name' => 'Rafi']);
    $this->patchJson("/api/v1/users/{$target->id}", ['password' => 'a-brand-new-password'])->assertOk();

    $note = $target->notifications()->firstOrFail();
    expect($note->data['body'])->toContain('Hello Rafi');

    // Someone else cannot read or mark it.
    $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('unread', 0);
    $this->postJson("/api/v1/me/notifications/{$note->id}/read")->assertNotFound();

    Passport::actingAs($target, [], 'api');
    $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.id', $note->id);
    $this->postJson("/api/v1/me/notifications/{$note->id}/read")->assertNoContent();
    $this->postJson('/api/v1/me/notifications/read-all')->assertNoContent();
    $this->getJson('/api/v1/me/notifications')->assertJsonPath('unread', 0);
});

it('guards the template screen', function () {
    $this->seed(NotificationsModuleSeeder::class);
    $id = NotificationTemplate::firstOrFail()->id;

    $this->getJson('/api/v1/notification-templates')->assertUnauthorized();
    actingAsRole('viewer', ['notification_templates.view']);
    $this->getJson('/api/v1/notification-templates')->assertOk()->assertJsonPath('data.0.key', 'account.password_changed');
    $this->patchJson("/api/v1/notification-templates/{$id}", ['subject' => 'x'])->assertForbidden();

    actingAsRole('editor', ['notification_templates.update']);
    $this->patchJson("/api/v1/notification-templates/{$id}", ['subject' => ''])->assertUnprocessable();
    $this->patchJson("/api/v1/notification-templates/{$id}", ['subject' => 'New', 'key' => 'other'])->assertOk()->assertJsonPath('data.key', 'account.password_changed');
});
