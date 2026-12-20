<?php

use App\Models\AuditLog;
use App\Models\NumberSeries;
use App\Services\NumberSeriesService;
use Database\Seeders\NumberSeriesModuleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

beforeEach(fn () => $this->seed(NumberSeriesModuleSeeder::class));

it('requires authentication', function () {
    $this->getJson('/api/v1/number-series')->assertUnauthorized();
    $this->patchJson('/api/v1/number-series/1', [])->assertUnauthorized();
});

it('forbids a user without permission', function () {
    actingAsRole('nobody');
    $id = NumberSeries::query()->value('id');

    $this->getJson('/api/v1/number-series')->assertForbidden();
    $this->getJson("/api/v1/number-series/{$id}")->assertForbidden();
    $this->patchJson("/api/v1/number-series/{$id}", ['prefix' => 'X-'])->assertForbidden();
});

it('forbids updating with view-only access', function () {
    actingAsRole('viewer', ['number_series.view']);
    $id = NumberSeries::query()->value('id');

    $this->getJson('/api/v1/number-series')->assertOk()->assertJsonCount(count(config('documents.types')), 'data');
    $this->patchJson("/api/v1/number-series/{$id}", ['prefix' => 'X-'])->assertForbidden();
});

it('has no create or delete', function () {
    actingAsRole('boss', ['number_series.view', 'number_series.update']);
    $id = NumberSeries::query()->value('id');

    $this->postJson('/api/v1/number-series', ['doc_type' => 'x'])->assertStatus(405);
    $this->deleteJson("/api/v1/number-series/{$id}")->assertStatus(405);
});

it('seeds one series per document type and re-seeding keeps the counter', function () {
    $series = NumberSeries::query()->where('doc_type', 'quotation')->first();
    $series->update(['next_number' => 42]);

    $this->seed(NumberSeriesModuleSeeder::class);

    expect(NumberSeries::count())->toBe(count(config('documents.types')))
        ->and($series->fresh()->next_number)->toBe(42);
});

it('updates the format and audits the change', function () {
    actingAsRole('boss', ['number_series.view', 'number_series.update']);
    $series = NumberSeries::query()->where('doc_type', 'quotation')->first();

    $this->patchJson("/api/v1/number-series/{$series->id}", ['prefix' => 'Q/', 'padding' => 5, 'year_reset' => false, 'next_number' => 10])
        ->assertOk()
        ->assertJsonPath('data.next_preview', 'Q/00010');

    expect(AuditLog::where(['auditable_type' => 'NumberSeries', 'event' => 'updated'])->exists())->toBeTrue();
});

it('never lowers the next number', function () {
    actingAsRole('boss', ['number_series.view', 'number_series.update']);
    $series = NumberSeries::query()->where('doc_type', 'quotation')->first();
    $series->update(['next_number' => 20]);

    $this->patchJson("/api/v1/number-series/{$series->id}", ['next_number' => 19])
        ->assertStatus(422)
        ->assertJsonPath('error.details.next_number.0', 'The next number cannot be lowered; a number is never reused.');
    $this->patchJson("/api/v1/number-series/{$series->id}", ['next_number' => 25])->assertOk();
});

it('cannot change the document type and validates the format', function () {
    actingAsRole('boss', ['number_series.view', 'number_series.update']);
    $series = NumberSeries::query()->where('doc_type', 'quotation')->first();

    $this->patchJson("/api/v1/number-series/{$series->id}", ['doc_type' => 'order'])->assertOk();
    expect($series->fresh()->doc_type)->toBe('quotation');

    $response = $this->patchJson("/api/v1/number-series/{$series->id}", ['prefix' => 'bad prefix!', 'padding' => 11])->assertStatus(422);
    expect(array_keys($response->json('error.details')))->toEqualCanonicalizing(['prefix', 'padding']);
});

it('issues consecutive numbers with prefix, year and padding', function () {
    $service = app(NumberSeriesService::class);

    expect($service->issue('quotation', 2026))->toBe('QT-2026-0001')
        ->and($service->issue('quotation', 2026))->toBe('QT-2026-0002');
});

it('starts again at 1 in a new year only when the series resets yearly', function () {
    $service = app(NumberSeriesService::class);
    $service->issue('quotation', 2026);
    $service->issue('quotation', 2026);
    $service->issue('order', 2026);
    NumberSeries::where('doc_type', 'order')->update(['year_reset' => false]);

    expect($service->issue('quotation', 2027))->toBe('QT-2027-0001')
        ->and($service->issue('order', 2027))->toBe('ORD-0002');
});

it('fails for an unknown document type', function () {
    app(NumberSeriesService::class)->issue('nonsense');
})->throws(ModelNotFoundException::class);

it('refuses a duplicate document type in the database', function () {
    NumberSeries::create(['doc_type' => 'quotation']);
})->throws(QueryException::class);
