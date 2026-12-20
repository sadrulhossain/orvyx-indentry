<?php

namespace App\Support;

/** Per-installation module switches (config/licence.php). A name that is not a licensable module is always on. */
final class Licence
{
    public static function enabled(string $module): bool
    {
        return ! in_array($module, config('licence.disabled'), true);
    }

    /** The module a permission such as "quotations.view" belongs to. */
    public static function enabledForPermission(?string $permission): bool
    {
        return $permission === null || self::enabled(explode('.', $permission, 2)[0]);
    }

    /** @return list<string> */
    public static function disabled(): array
    {
        return array_values(array_intersect(config('licence.modules'), config('licence.disabled')));
    }
}
