<?php

use App\Support\Settings;
use Database\Seeders\SettingsModuleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->seed(SettingsModuleSeeder::class));

it('requires authentication', function () {
    $this->getJson('/api/v1/settings')->assertUnauthorized();
});

it('forbids reading without settings.view', function () {
    actingAsRole('nobody');

    $this->getJson('/api/v1/settings')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
});

it('shows the seeded defaults', function () {
    actingAsRole('viewer', ['settings.view']);

    $this->getJson('/api/v1/settings')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'My Company')
        ->assertJsonPath('data.base_currency', 'USD')
        ->assertJsonPath('data.date_format', 'd/m/Y')
        ->assertJsonPath('data.bank_accounts', [])
        ->assertJsonPath('data.second_language', false);
});

it('forbids updating with view-only access, before validating', function () {
    actingAsRole('viewer', ['settings.view']);

    $this->putJson('/api/v1/settings', ['email' => 'not-an-email'])->assertForbidden();
});

it('updates the company profile, bank accounts and document text', function () {
    actingAsRole('editor', ['settings.view', 'settings.update']);

    $bank = ['bank' => 'Sample Bank', 'branch' => 'Main', 'account_name' => 'Acme Trading', 'account_number' => '0001112223', 'swift' => 'SMPLBDDH', 'currency' => 'USD'];

    $this->patchJson('/api/v1/settings', [
        'company_name' => 'Acme Trading',
        'email' => 'hello@acme.test',
        'website' => 'https://acme.test',
        'bank_accounts' => [$bank],
        'doc_header' => 'Acme Trading, Sample Road',
        'doc_footer' => 'Thank you',
        'base_currency' => 'BDT',
        'date_format' => 'Y-m-d',
    ])
        ->assertOk()
        ->assertJsonPath('data.company_name', 'Acme Trading')
        ->assertJsonPath('data.bank_accounts.0.account_number', '0001112223')
        ->assertJsonPath('data.date_format', 'Y-m-d');

    expect(Settings::get('base_currency'))->toBe('BDT')
        ->and(Settings::get('phone'))->toBeNull(); // untouched by a partial update
});

it('keeps bank accounts out of the public settings', function () {
    Settings::set(['bank_accounts' => [['bank' => 'B', 'account_name' => 'N', 'account_number' => '1']], 'doc_header' => 'secret header']);

    $body = $this->getJson('/api/v1/public/settings')->assertOk()->getContent();
    expect($body)->not->toContain('bank_accounts')->not->toContain('secret header');
});

it('rejects invalid input', function () {
    actingAsRole('editor', ['settings.view', 'settings.update']);

    $response = $this->putJson('/api/v1/settings', [
        'company_name' => '',
        'email' => 'nope',
        'base_currency' => 'usd',
        'date_format' => 'nonsense',
        'bank_accounts' => [['bank' => 'B']],
    ])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    expect(array_keys($response->json('error.details')))
        ->toEqualCanonicalizing(['company_name', 'email', 'base_currency', 'date_format', 'bank_accounts.0.account_name', 'bank_accounts.0.account_number']);
});

it('switches the second language on only when the installation has one', function () {
    actingAsRole('editor', ['settings.view', 'settings.update']);

    config(['locales.second' => null]);
    $this->patchJson('/api/v1/settings', ['second_language' => true])->assertStatus(422);

    config(['locales.second' => 'bn']);
    $this->patchJson('/api/v1/settings', ['second_language' => true])->assertOk()->assertJsonPath('data.second_language', true);
});

it('is edit-only', function () {
    actingAsRole('editor', ['settings.view', 'settings.update']);

    $this->postJson('/api/v1/settings', [])->assertStatus(405);
    $this->deleteJson('/api/v1/settings')->assertStatus(405);

});

it('uploads, replaces and removes the logo and favicon', function () {
    Storage::fake('uploads');
    actingAsRole('editor', ['settings.view', 'settings.update']);
    $accept = ['Accept' => 'application/json'];

    foreach (['logo', 'favicon'] as $kind) {
        $this->post("/api/v1/settings/{$kind}", ['image' => UploadedFile::fake()->image('a.png', 200, 200)], $accept)
            ->assertOk()
            ->assertJsonStructure(['data' => [$kind => ['url', 'webp']]]);
        $path = Settings::get($kind);
        expect($path)->toMatch('#^site/[a-z0-9]{32}/original\.png$#');

        $this->deleteJson("/api/v1/settings/{$kind}")->assertOk()->assertJsonPath("data.{$kind}", null);
    }

    expect(Storage::disk('uploads')->allFiles())->toBe([]);

    actingAsRole('viewer', ['settings.view']);
    $this->post('/api/v1/settings/logo', ['image' => UploadedFile::fake()->image('a.png')], $accept)->assertForbidden();
});

it('accepts an .ico favicon but not as a logo', function () {
    Storage::fake('uploads');
    actingAsRole('editor', ['settings.view', 'settings.update']);
    $accept = ['Accept' => 'application/json'];

    $this->post('/api/v1/settings/favicon', ['image' => UploadedFile::fake()->create('favicon.ico', 1, 'image/vnd.microsoft.icon')], $accept)->assertOk();
    expect(Settings::get('favicon'))->toMatch('#^site/[a-z0-9]{32}/original\.ico$#');

    $this->post('/api/v1/settings/logo', ['image' => UploadedFile::fake()->create('logo.ico', 1, 'image/vnd.microsoft.icon')], $accept)->assertUnprocessable();
});

it('serves only public settings without authentication', function () {
    config(['settings.settings.internal_note' => ['type' => 'string', 'default' => 'x', 'public' => false, 'rules' => ['nullable', 'string']]]);

    $keys = array_keys($this->getJson('/api/v1/public/settings')->assertOk()->json('data'));
    expect($keys)->toContain('company_name', 'base_currency')->not->toContain('internal_note', 'secrets_set');

    actingAsRole('viewer', ['settings.view']);
    $this->getJson('/api/v1/settings')->assertJsonPath('data.internal_note', 'x');
});

it('stores secrets encrypted and never returns them', function () {
    config(['settings.settings.smtp_password' => ['type' => 'secret', 'default' => null, 'public' => true, 'rules' => ['nullable', 'string', 'max:200']]]);
    actingAsRole('editor', ['settings.view', 'settings.update']);

    $this->getJson('/api/v1/settings')->assertJsonPath('data.secrets_set.smtp_password', false);

    $response = $this->patchJson('/api/v1/settings', ['smtp_password' => 'hunter2'])->assertOk()
        ->assertJsonPath('data.secrets_set.smtp_password', true);
    expect($response->getContent())->not->toContain('hunter2')
        ->and(array_keys($response->json('data')))->not->toContain('smtp_password');

    $raw = DB::table('setting_values')->where('key', 'smtp_password')->value('value');
    expect($raw)->not->toContain('hunter2')->and(Settings::get('smtp_password'))->toBe('hunter2');

    // A secret is never public, even when declared so.
    expect($this->getJson('/api/v1/public/settings')->getContent())->not->toContain('hunter2')->not->toContain('smtp_password');

    $this->patchJson('/api/v1/settings', ['smtp_password' => null])->assertJsonPath('data.secrets_set.smtp_password', false);
    expect(Settings::get('smtp_password'))->toBeNull();
});

it('resets a setting to its default with null and ignores undeclared or image keys', function () {
    actingAsRole('editor', ['settings.view', 'settings.update']);

    $this->patchJson('/api/v1/settings', ['doc_header' => 'Hi', 'logo' => 'x/y.png', 'bogus' => 1])->assertOk();
    expect(Settings::get('doc_header'))->toBe('Hi')->and(Settings::get('logo'))->toBeNull()->and(DB::table('setting_values')->where('key', 'bogus')->exists())->toBeFalse();

    $this->patchJson('/api/v1/settings', ['doc_header' => null])->assertOk()->assertJsonPath('data.doc_header', null);
});
