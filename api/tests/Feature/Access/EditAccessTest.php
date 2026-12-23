<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function webSession(User $user): void
{
    DB::table('sessions')->insert(['id' => 'sess'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
}

it('ends the login-page session when someone is signed out everywhere or suspended', function () {
    actingAsRole('helpdesk', ['users.view', 'users.update']);
    $first = User::factory()->create();
    $second = User::factory()->create();
    webSession($first);
    webSession($second);

    $this->deleteJson("/api/v1/users/{$first->id}/sessions")->assertNoContent();
    $this->patchJson("/api/v1/users/{$second->id}", ['status' => 'suspended'])->assertOk()->assertJsonPath('data.status', 'suspended');

    expect(DB::table('sessions')->count())->toBe(0);
});

it('saves a user or role that already holds more than the editor may grant', function () {
    Role::findOrCreate('big', 'api')->givePermissionTo(Permission::findOrCreate('settings.update', 'api'));
    actingAsRole('editor', ['users.update', 'roles.update']);
    $target = User::factory()->create()->assignRole('big');

    $this->patchJson("/api/v1/users/{$target->id}", ['name' => 'Renamed', 'roles' => ['big']])->assertOk()->assertJsonPath('data.roles', ['big']);
    $this->patchJson('/api/v1/roles/'.Role::findByName('big', 'api')->id, ['permissions' => ['settings.update', 'users.update']])->assertOk();

    $this->getJson('/api/v1/users/roles')->assertOk()->assertJsonFragment(['name' => 'big', 'assignable' => false]);
});

it('lets any user change their photo and email, the email only with the password', function () {
    Storage::fake('uploads');
    $user = actingAsRole('nobody');

    $this->patchJson('/api/v1/me', ['email' => 'new@example.test'])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['current_password']]]);
    $this->patchJson('/api/v1/me', ['email' => 'new@example.test', 'current_password' => 'password'])->assertOk()->assertJsonPath('data.email', 'new@example.test');

    $this->postJson('/api/v1/me/image', ['image' => UploadedFile::fake()->image('me.png')])->assertOk()->assertJsonStructure(['data' => ['image' => ['url']]]);
    expect($user->refresh()->image)->not->toBeNull();
    $this->deleteJson('/api/v1/me/image')->assertOk()->assertJsonPath('data.image', null);
});

it('lets only a user editor change another photo', function () {
    Storage::fake('uploads');
    $target = User::factory()->create();

    actingAsRole('nobody');
    $this->postJson("/api/v1/users/{$target->id}/image", ['image' => UploadedFile::fake()->image('a.png')])->assertForbidden();

    actingAsRole('editor', ['users.update']);
    $this->postJson("/api/v1/users/{$target->id}/image", ['image' => UploadedFile::fake()->image('a.png')])->assertOk()->assertJsonStructure(['data' => ['image' => ['url']]]);
});

it('sends an expired login form back to the form', function () {
    Route::post('login', fn () => throw new TokenMismatchException)->middleware('web');

    $this->post('/login')->assertRedirect(route('login'))->assertSessionHasErrors('email');
});
