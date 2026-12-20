<?php

use App\Models\Menu;
use App\Support\Licence;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Route::middleware(['api', 'auth:api', 'licence:crm'])->get('/api/v1/_licence-probe', fn () => response()->json(['ok' => true]));
});

it('serves a module that is licensed', function () {
    actingAsRole('boss');

    $this->getJson('/api/v1/_licence-probe')->assertOk();
});

it('answers 404 for the routes of a switched-off module', function () {
    config(['licence.disabled' => ['crm']]);
    actingAsRole('boss');

    $this->getJson('/api/v1/_licence-probe')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('hides a switched-off module from the menu and keeps the others', function () {
    $group = Menu::create(['title' => 'Sales', 'sort' => 1]);
    Menu::create(['parent_id' => $group->id, 'title' => 'Leads', 'permission_name' => 'crm.view', 'path' => '/leads', 'sort' => 1]);
    Menu::create(['parent_id' => $group->id, 'title' => 'Orders', 'permission_name' => 'orders.view', 'path' => '/orders', 'sort' => 2]);
    actingAsRole('boss', ['crm.view', 'orders.view']);

    $titles = fn () => collect($this->getJson('/api/v1/me/menus')->assertOk()->json('data.0.children'))->pluck('title')->all();

    expect($titles())->toBe(['Leads', 'Orders']);

    config(['licence.disabled' => ['crm']]);
    expect($titles())->toBe(['Orders']);

    config(['licence.disabled' => ['crm', 'orders']]);
    expect($this->getJson('/api/v1/me/menus')->json('data'))->toBe([]); // the empty group disappears too
});

it('hides it even from the superadmin', function () {
    config(['licence.disabled' => ['crm']]);
    $menu = Menu::create(['title' => 'Leads', 'permission_name' => 'crm.view', 'path' => '/leads']);
    $user = actingAsRole('boss');
    $user->assignRole(Role::findOrCreate(config('access.superadmin_role'), 'api'));

    expect($this->getJson('/api/v1/me/menus')->json('data'))->toBe([])
        ->and($menu->exists)->toBeTrue();
});

it('treats core and unknown modules as always on', function () {
    config(['licence.disabled' => ['crm']]);

    expect(Licence::enabled('users'))->toBeTrue()
        ->and(Licence::enabled('crm'))->toBeFalse()
        ->and(Licence::enabledForPermission('crm.view'))->toBeFalse()
        ->and(Licence::enabledForPermission(null))->toBeTrue()
        ->and(Licence::disabled())->toBe(['crm']);
});
