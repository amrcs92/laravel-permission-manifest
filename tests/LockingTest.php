<?php

use Amrcs92\PermissionManifest\Exceptions\LockedPermissionException;
use Amrcs92\PermissionManifest\Facades\PermissionManifest;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    config()->set('permission-manifest.permissions', ['posts-view', 'posts-edit']);
    config()->set('permission-manifest.lock_manifest_permissions', true);
});

it('blocks renaming a manifest permission', function () {
    $permission = Permission::findOrCreate('posts-view', 'web');

    expect(fn () => $permission->update(['name' => 'posts-read']))
        ->toThrow(LockedPermissionException::class, 'Permission [posts-view] is in the permission manifest and cannot be renamed. Change config/permission-manifest.php instead.');

    expect(Permission::where('name', 'posts-view')->exists())->toBeTrue();
});

it('blocks moving a manifest permission to another guard', function () {
    $permission = Permission::findOrCreate('posts-view', 'web');

    expect(fn () => $permission->update(['guard_name' => 'api']))->toThrow(LockedPermissionException::class);
});

it('blocks deleting a manifest permission', function () {
    $permission = Permission::findOrCreate('posts-view', 'web');

    expect(fn () => $permission->delete())
        ->toThrow(LockedPermissionException::class, 'Permission [posts-view] is in the permission manifest and cannot be deleted. Change config/permission-manifest.php instead.');

    expect(Permission::where('name', 'posts-view')->exists())->toBeTrue();
});

it('allows saving a manifest permission without renaming it', function () {
    $permission = Permission::findOrCreate('posts-view', 'web');
    $permission->updated_at = now()->addMinute();

    expect($permission->save())->toBeTrue();
});

it('allows renaming and deleting permissions that are not in the manifest', function () {
    $permission = Permission::findOrCreate('reports-view', 'web');

    $permission->update(['name' => 'reports-read']);
    $permission->delete();

    expect(Permission::count())->toBe(0);
});

it('allows changing a permission with the same name in another guard', function () {
    $permission = Permission::findOrCreate('posts-view', 'api');

    $permission->update(['name' => 'posts-read']);
    $permission->delete();

    expect(Permission::count())->toBe(0);
});

it('allows everything when locking is disabled', function () {
    config()->set('permission-manifest.lock_manifest_permissions', false);
    $permission = Permission::findOrCreate('posts-view', 'web');

    $permission->update(['name' => 'posts-read']);
    $permission->delete();

    expect(Permission::count())->toBe(0);
});

it('tells a UI which permissions are locked', function () {
    expect(PermissionManifest::isLocked('posts-view'))->toBeTrue()
        ->and(PermissionManifest::isLocked('reports-view'))->toBeFalse()
        ->and(PermissionManifest::isLocked('posts-view', 'api'))->toBeFalse();
});

it('reports nothing as locked when locking is disabled', function () {
    config()->set('permission-manifest.lock_manifest_permissions', false);

    expect(PermissionManifest::isLocked('posts-view'))->toBeFalse();
});
