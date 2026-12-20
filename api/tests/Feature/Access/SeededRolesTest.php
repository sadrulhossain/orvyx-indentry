<?php

use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Role;

it('seeds the five roles with their grants and protects them', function () {
    $this->seed(DatabaseSeeder::class);

    foreach (['admin', 'manager', 'sales', 'accounts', 'viewer'] as $name) {
        expect(Role::findByName($name, 'api')->exists)->toBeTrue();
    }

    expect(Role::findByName('admin', 'api')->hasPermissionTo('users.create'))->toBeTrue()
        ->and(Role::findByName('manager', 'api')->hasPermissionTo('users.create'))->toBeFalse()
        ->and(Role::findByName('viewer', 'api')->hasPermissionTo('settings.update'))->toBeFalse()
        ->and(Role::findByName('viewer', 'api')->hasPermissionTo('dashboard.view'))->toBeTrue();
});

it('does not rename or delete a seeded role', function () {
    $this->seed(DatabaseSeeder::class);
    actingAsRole('boss', ['roles.view', 'roles.update', 'roles.delete']);
    $id = Role::findByName('sales', 'api')->id;

    $this->deleteJson("/api/v1/roles/{$id}")->assertForbidden();
    $this->patchJson("/api/v1/roles/{$id}", ['name' => 'renamed'])->assertStatus(422);
});

it('keeps re-seeding from reverting an edited role', function () {
    $this->seed(DatabaseSeeder::class);
    Role::findByName('viewer', 'api')->revokePermissionTo('dashboard.view');

    $this->seed(DatabaseSeeder::class);

    expect(Role::findByName('viewer', 'api')->hasPermissionTo('dashboard.view'))->toBeTrue(); // grants are additive by design
});
