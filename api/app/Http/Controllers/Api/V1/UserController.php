<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AssignableRoles;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\MediaService;
use App\Support\Audit;
use App\Support\ListQuery;
use App\Support\Notify;
use App\Support\UserList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * List users
     *
     * Paginated, 15 per page, oldest first. `search` matches name and email; `sort` takes `name`, `email` or
     * `created_at` (prefix `-` for descending); `status` is `active` or `suspended`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UserResource::collection(
            UserList::query($request)->with('roles')->paginate(ListQuery::perPage($request))->withQueryString(),
        );
    }

    /** Show a user */
    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user->load('roles'));
    }

    /** Create a user */
    public function store(StoreUserRequest $request): UserResource
    {
        $data = $request->validated();
        $user = User::query()->create(collect($data)->only(['name', 'email', 'password'])->all());
        $user->syncRoles($data['roles'] ?? []);
        Audit::record('roles_changed', $user, [], ['roles' => $user->roles->pluck('name')->sort()->values()->all()]);

        return new UserResource($user->load('roles'));
    }

    /**
     * Update a user
     *
     * A blank password keeps the current one. `status` is `active` or `suspended`. `roles` replaces the user's roles (roles you may not assign, such as the superadmin role, are kept as they are); a new password signs the user out everywhere.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $data = $request->validated();
        $fields = collect($data)->only(['name', 'email', 'password'])->all();

        if (($fields['password'] ?? null) === null) {
            unset($fields['password']);
        }

        $status = $data['status'] ?? null;
        $statusChanged = $status !== null && ($status === 'suspended') !== $user->isSuspended();

        if ($statusChanged) {
            Gate::authorize('suspend', $user);
        }

        $user->update($fields);

        if ($statusChanged) {
            $user->forceFill(['suspended_at' => $status === 'suspended' ? now() : null])->save();

            if ($status === 'suspended') {
                $user->revokeSessions();
            }
        }

        if (isset($fields['password'])) {
            $user->revokeSessions();

            if ($user->isNot($request->user())) {
                Notify::send([$user], 'account.password_changed', ['name' => $user->name]);
            }
        }

        if (array_key_exists('roles', $data)) {
            // Roles the actor may not assign (the superadmin role, roles above their own permissions) stay as they are.
            $keep = $user->roles->pluck('name')->diff(AssignableRoles::names($request->user()))->all();
            $before = $user->roles->pluck('name')->sort()->values()->all();
            $user->syncRoles(array_values(array_unique([...$data['roles'], ...$keep])));
            $after = $user->load('roles')->roles->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                Audit::record('roles_changed', $user, ['roles' => $before], ['roles' => $after]);
            }
        }

        return new UserResource($user->load('roles'));
    }

    /**
     * Roles for the user form
     *
     * Every role but the superadmin; `assignable` is false for a role with permissions you do not hold.
     * Needs `users.create` or `users.update`.
     */
    public function roles(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create', User::class) || $request->user()->can('users.update'), 403);

        $assignable = AssignableRoles::names($request->user());

        return response()->json(['data' => Role::query()->where('guard_name', 'api')->where('name', '!=', config('access.superadmin_role'))->orderBy('name')->pluck('name')
            ->map(fn (string $name) => ['name' => $name, 'assignable' => $assignable->contains($name)])->all()]);
    }

    /** Delete a user (never yourself) */
    public function destroy(User $user, MediaService $media): Response
    {
        Gate::authorize('delete', $user);
        $user->tokens()->delete();
        $user->endWebSessions();
        $media->delete($user->image);
        $user->delete();

        return response()->noContent();
    }
}
