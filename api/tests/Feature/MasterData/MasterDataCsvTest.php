<?php

use App\Models\Country;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\PaymentTerm;
use App\Models\Port;
use Database\Seeders\MasterDataModuleSeeder;
use Illuminate\Http\UploadedFile;

function mdCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('list.csv', $content);
}

beforeEach(function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('boss', ['master_data.view', 'master_data.create', 'currencies.view', 'currencies.create']);
});

it('exports a list with references written as codes', function () {
    $csv = $this->get('/api/v1/master/ports/export')->assertOk()->streamedContent();

    expect($csv)->toContain('code,name,country_code,mode,active')->toContain('CNSHA,Shanghai,CN,sea,yes')->toContain('BDDAC,"Dhaka (air)",BD,air,yes');
});

it('exports with the same search and filter as the list', function () {
    $csv = $this->get('/api/v1/master/ports/export?search=Busan')->assertOk()->streamedContent();

    expect($csv)->toContain('KRPUS')->not->toContain('CNSHA');
});

it('neutralises a formula in an exported cell', function () {
    Port::where('code', 'CNSHA')->update(['name' => '=HYPERLINK("http://x")']);

    expect($this->get('/api/v1/master/ports/export')->streamedContent())->toContain("'=HYPERLINK");
});

it('round-trips: an export imports into an empty list', function () {
    $csv = $this->get('/api/v1/master/payment_terms/export')->streamedContent();
    PaymentTerm::query()->forceDelete();

    $this->post('/api/v1/master/payment_terms/import', ['file' => mdCsv($csv)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.imported', 4)->assertJsonPath('data.errors', []);
    expect(PaymentTerm::count())->toBe(4);
});

it('imports rows and resolves references by code', function () {
    $csv = "code,name,country_code,mode,active\nPK1,Port One,BD,sea,yes\nPK2,Port Two,CN,air,no\n";

    $this->post('/api/v1/master/ports/import', ['file' => mdCsv($csv)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.imported', 2);

    expect(Port::where('code', 'PK2')->first())->toMatchArray(['mode' => 'air', 'active' => false])
        ->and(Port::where('code', 'PK1')->first()->country_id)->toBe(Country::where('code', 'BD')->value('id'));
});

it('names the line, column and problem of every bad row and imports nothing', function () {
    $before = Port::count();
    $csv = "code,name,country_code,mode,active\nOK1,Fine,BD,sea,yes\nCNSHA,Duplicate code,BD,sea,yes\nOK2,,BD,sea,yes\nOK3,Bad country,XX,sea,yes\nOK4,Bad mode,BD,rail,yes\nOK1,Repeated in file,BD,sea,yes\n";

    $response = $this->post('/api/v1/master/ports/import', ['file' => mdCsv($csv)], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('data.imported', 0);

    $errors = collect($response->json('data.errors'))->map(fn ($e) => "{$e['line']}:{$e['column']}")->all();
    expect($errors)->toEqualCanonicalizing(['3:code', '4:name', '5:country_code', '6:mode', '7:code'])
        ->and(Port::count())->toBe($before);
});

it('rejects a file with missing columns, no rows or the wrong type', function () {
    $this->post('/api/v1/master/ports/import', ['file' => mdCsv("code,name\nA,B\n")], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('error.details.file.0', 'Missing columns: country_code, mode, active.');
    $this->post('/api/v1/master/ports/import', ['file' => mdCsv("code,name,country_code,mode,active\n")], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/api/v1/master/ports/import', ['file' => UploadedFile::fake()->create('x.txt', 1)], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/api/v1/master/ports/import', [], ['Accept' => 'application/json'])->assertStatus(422);
});

it('needs the create permission to import and view to export', function () {
    actingAsRole('reader', ['master_data.view']);

    $this->get('/api/v1/master/ports/export')->assertOk();
    $this->post('/api/v1/master/ports/import', ['file' => mdCsv("code,name,country_code,mode,active\nA1,B,BD,sea,yes\n")], ['Accept' => 'application/json'])->assertForbidden();
});

it('updates an existing exchange rate on import and adds new ones', function () {
    $date = now()->startOfMonth()->toDateString();
    $csv = "rate_date,from_currency_code,to_currency_code,rate\n{$date},USD,BDT,123.45\n2026-02-01,EUR,BDT,131\n";

    $this->post('/api/v1/master/exchange_rates/import', ['file' => mdCsv($csv)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.imported', 2);

    $usd = Currency::where('code', 'USD')->value('id');
    expect(ExchangeRate::where(['rate_date' => $date, 'from_currency_id' => $usd])->count())->toBe(1)
        ->and(ExchangeRate::where(['rate_date' => $date, 'from_currency_id' => $usd])->value('rate'))->toBe('123.45000000')
        ->and(ExchangeRate::count())->toBe(6);
});

it('rejects a bad exchange rate row by line', function () {
    $csv = "rate_date,from_currency_code,to_currency_code,rate\n2026-02-01,USD,USD,5\n2026-02-02,USD,BDT,-1\n2026-13-45,USD,BDT,5\n";

    $response = $this->post('/api/v1/master/exchange_rates/import', ['file' => mdCsv($csv)], ['Accept' => 'application/json'])->assertStatus(422);

    expect(collect($response->json('data.errors'))->map(fn ($e) => "{$e['line']}:{$e['column']}")->all())->toEqualCanonicalizing(['2:to_currency_code', '3:rate', '4:rate_date']);
});

it('answers 404 for the CSV of a switched-off module', function () {
    config(['licence.disabled' => ['currencies']]);

    $this->get('/api/v1/master/currencies/export')->assertNotFound();
    $this->post('/api/v1/master/currencies/import', [], ['Accept' => 'application/json'])->assertNotFound();
});
