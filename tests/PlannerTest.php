<?php

use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function manifest(array $permissions, array $roles, string $drift = 'report'): Manifest
{
    return Manifest::fromConfig([
        'guard' => 'web',
        'permissions' => $permissions,
        'roles' => $roles,
        'drift' => $drift,
    ]);
}

/** Creates a role in the database with these permissions granted. */
function roleWith(string $role, array $permissions = [], string $guard = 'web'): Role
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, $guard);
    }

    return tap(Role::findOrCreate($role, $guard))->givePermissionTo($permissions);
}

/** Records grants as made by an earlier apply. */
function lastApplied(string $role, array $permissions, string $guard = 'web'): void
{
    foreach ($permissions as $permission) {
        DB::table('permission_manifest_state')->insert([
            'role_name' => $role,
            'permission_name' => $permission,
            'guard_name' => $guard,
            'applied_at' => now(),
        ]);
    }
}

function plan(Manifest $manifest)
{
    return app(Planner::class)->plan($manifest);
}

it('has no changes when the database matches the manifest', function () {
    roleWith('editor', ['posts-view']);
    lastApplied('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->hasChanges())->toBeFalse()
        ->and($plan->permissionsToCreate)->toBe([])
        ->and($plan->rolesToCreate)->toBe([]);
});

it('creates manifest permissions missing from the database', function () {
    Permission::findOrCreate('posts-view', 'web');

    $plan = plan(manifest(['posts-view', 'posts-edit', 'posts-delete'], []));

    expect($plan->permissionsToCreate)->toBe(['posts-delete', 'posts-edit'])
        ->and($plan->hasChanges())->toBeTrue();
});

it('creates manifest roles missing from the database', function () {
    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->rolesToCreate)->toBe(['editor'])
        ->and($plan->role('editor')->grant)->toBe(['posts-view']);
});

it('grants a permission added to the manifest', function () {
    roleWith('editor', ['posts-view']);
    lastApplied('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]));

    expect($plan->role('editor')->grant)->toBe(['posts-edit'])
        ->and($plan->role('editor')->revoke)->toBe([])
        ->and($plan->role('editor')->drift)->toBe([]);
});

it('revokes a grant removed from the manifest since the last apply', function () {
    roleWith('editor', ['posts-view', 'posts-archive']);
    lastApplied('editor', ['posts-view', 'posts-archive']);

    $plan = plan(manifest(['posts-view', 'posts-archive'], ['editor' => ['posts-view']]));

    expect($plan->role('editor')->revoke)->toBe(['posts-archive'])
        ->and($plan->role('editor')->grant)->toBe([]);
});

it('leaves a grant made in the UI alone', function () {
    roleWith('editor', ['posts-view', 'reports-view']);
    lastApplied('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->role('editor')->keep)->toBe(['reports-view'])
        ->and($plan->role('editor')->revoke)->toBe([])
        ->and($plan->hasChanges())->toBeFalse();
});

it('reports a manifest grant that an admin revoked in the UI as drift', function () {
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);

    $plan = plan(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]));

    expect($plan->role('editor')->drift)->toBe(['posts-edit'])
        ->and($plan->role('editor')->grant)->toBe([])
        ->and($plan->restoresDrift)->toBeFalse()
        ->and($plan->hasChanges())->toBeTrue();
});

it('marks drift for restoring when the drift strategy is restore', function () {
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);

    $plan = plan(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']], 'restore'));

    expect($plan->role('editor')->drift)->toBe(['posts-edit'])
        ->and($plan->restoresDrift)->toBeTrue();
});

it('gives a wildcard role every permission, including ones made in the UI', function () {
    roleWith('admin', ['posts-view']);
    Permission::findOrCreate('reports-export', 'web');

    $plan = plan(manifest(['posts-view', 'posts-edit'], ['admin' => '*']));

    expect($plan->role('admin')->grant)->toBe(['posts-edit', 'reports-export']);
});

it('grants a wildcard role a permission revoked in the UI again instead of reporting drift', function () {
    roleWith('admin', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('admin', ['posts-view', 'posts-edit']);

    $plan = plan(manifest(['posts-view', 'posts-edit'], ['admin' => '*']));

    expect($plan->role('admin')->grant)->toBe(['posts-edit'])
        ->and($plan->role('admin')->drift)->toBe([]);
});

it('takes ownership of a manifest grant the role already has, without changes', function () {
    roleWith('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->role('editor')->grant)->toBe([])
        ->and($plan->role('editor')->keep)->toBe([])
        ->and($plan->hasChanges())->toBeFalse();
});

it('does not revoke a removed grant that an admin already revoked', function () {
    roleWith('editor', ['posts-view', 'posts-archive'])->revokePermissionTo('posts-archive');
    lastApplied('editor', ['posts-view', 'posts-archive']);

    $plan = plan(manifest(['posts-view', 'posts-archive'], ['editor' => ['posts-view']]));

    expect($plan->role('editor')->revoke)->toBe([])
        ->and($plan->hasChanges())->toBeFalse();
});

it('revokes the managed grants of a role removed from the manifest', function () {
    roleWith('editor', ['posts-view', 'reports-view']);
    lastApplied('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view'], []));

    expect($plan->role('editor')->revoke)->toBe(['posts-view'])
        ->and($plan->role('editor')->keep)->toBe(['reports-view']);
});

it('grants everything to a manifest role that was deleted from the database', function () {
    Permission::findOrCreate('posts-view', 'web');
    lastApplied('editor', ['posts-view']);

    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->rolesToCreate)->toBe(['editor'])
        ->and($plan->role('editor')->grant)->toBe(['posts-view'])
        ->and($plan->role('editor')->drift)->toBe([]);
});

it('ignores roles, permissions and state of other guards', function () {
    roleWith('editor', ['posts-view', 'posts-edit'], 'api');
    lastApplied('editor', ['posts-edit'], 'api');

    $plan = plan(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->permissionsToCreate)->toBe(['posts-view'])
        ->and($plan->rolesToCreate)->toBe(['editor'])
        ->and($plan->role('editor')->grant)->toBe(['posts-view'])
        ->and($plan->role('editor')->revoke)->toBe([]);
});

it('ignores roles that are not in the manifest and were never managed', function () {
    roleWith('support', ['posts-view']);

    $plan = plan(manifest(['posts-view'], []));

    expect($plan->roles)->toBe([]);
});

it('counts the changes for the summary', function () {
    roleWith('editor', ['posts-view', 'posts-edit', 'posts-archive'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit', 'posts-archive']);

    $plan = plan(manifest(
        ['posts-view', 'posts-edit', 'posts-archive', 'posts-delete'],
        ['editor' => ['posts-view', 'posts-edit', 'posts-delete']],
    ));

    expect($plan->counts())->toBe([
        'permissions' => 1,
        'roles' => 0,
        'grants' => 1,
        'revokes' => 1,
        'drift' => 1,
    ]);
});
