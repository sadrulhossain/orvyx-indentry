<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * List permissions
     *
     * `data` is every permission name (`<module>.<action>`). `groups` lists them per module with the label
     * declared in config/permissions.php, for the role matrix. Needs `roles.view`, or `menus.create` or
     * `menus.update` (the menu form picks a permission from this list).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('roles.view') || $user->can('menus.create') || $user->can('menus.update'), 403);

        $labels = PermissionCatalog::all();
        $names = Permission::query()->where('guard_name', PermissionCatalog::GUARD)->orderBy('name')->pluck('name');

        return response()->json([
            'data' => $names,
            'groups' => $names->groupBy(fn (string $name) => explode('.', $name)[0])->map(
                fn ($group) => $group->map(fn (string $name) => ['name' => $name, 'label' => $labels[$name] ?? null])->values(),
            ),
        ]);
    }
}
