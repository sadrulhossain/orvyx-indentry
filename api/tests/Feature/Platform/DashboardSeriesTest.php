<?php

use App\Models\AuditLog;
use App\Models\User;

it('counts changes for each of the last 14 days, only for users who may read the audit log', function () {
    actingAsRole('auditor', ['dashboard.view', 'audit.view']);
    $series = fn (): array => $this->getJson('/api/v1/dashboard')->assertOk()->json('series.changes_by_day');
    $before = $series();

    User::factory()->count(2)->create();
    AuditLog::query()->toBase()->insert(['event' => 'old', 'created_at' => now()->subDays(20)]);
    $after = $series();

    // The two new users are counted today; the 20-day-old entry is outside the window.
    expect($after)->toHaveCount(14)
        ->and($after[13]['date'])->toBe(now()->toDateString())
        ->and($after[0]['date'])->toBe(now()->subDays(13)->toDateString())
        ->and(array_sum(array_column($after, 'count')) - array_sum(array_column($before, 'count')))->toBe(2);

    actingAsRole('viewer', ['dashboard.view']);
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonMissingPath('series.changes_by_day');
});
