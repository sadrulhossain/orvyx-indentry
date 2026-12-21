<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Expiry of a permission or certificate: expired, expiring (inside the warning window) or fine. */
final class Expiry
{
    /** @return 'expired'|'expiring'|null */
    public static function status(?CarbonInterface $date, ?CarbonInterface $today = null): ?string
    {
        if ($date === null) {
            return null;
        }

        $today ??= now();

        return match (true) {
            $date->toDateString() < $today->toDateString() => 'expired',
            $date->toDateString() <= $today->copy()->addDays(config('parties.expiry_warning_days'))->toDateString() => 'expiring',
            default => null,
        };
    }
}
