<?php

use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(TestCase::class)->in(__DIR__);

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
