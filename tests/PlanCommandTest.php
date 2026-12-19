<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function configureManifest(array $permissions, array $roles, string $drift = 'report'): void
{
    config()->set('permission-manifest.permissions', $permissions);
    config()->set('permission-manifest.roles', $roles);
    config()->set('permission-manifest.drift', $drift);
}

function runPlan(): array
{
    $code = Artisan::call('permission-manifest:plan');

    return [$code, str_replace("\r\n", "\n", Artisan::output())];
}

function editorWithEveryKindOfChange(): void
{
    $editor = Role::findOrCreate('editor', 'web');
    foreach (['posts-view', 'posts-edit', 'posts-archive', 'reports-view'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $editor->givePermissionTo(['posts-view', 'posts-archive', 'reports-view']);

    foreach (['posts-view', 'posts-edit', 'posts-archive'] as $name) {
        DB::table('permission_manifest_state')->insert([
            'role_name' => 'editor', 'permission_name' => $name, 'guard_name' => 'web', 'applied_at' => now(),
        ]);
    }

    configureManifest(
        ['posts-view', 'posts-edit', 'posts-archive', 'posts-delete'],
        ['editor' => ['posts-view', 'posts-edit', 'posts-delete']],
    );
}

it('prints every kind of change and exits with 2', function () {
    editorWithEveryKindOfChange();

    [$code, $output] = runPlan();

    expect($code)->toBe(2)
        ->and($output)->toBe(<<<'TXT'
        Permissions
          + posts-delete

        Roles
          editor
            ~ grant  posts-delete
            - revoke posts-archive          (removed from manifest)
            ! drift  posts-edit             (manifest grant revoked in the UI)
            = keep   reports-view           (granted in the UI, not managed)

        Plan: 1 permission to create, 1 grant, 1 revoke, 1 drift.

        TXT);
});

it('says drift will be restored when the drift strategy is restore', function () {
    editorWithEveryKindOfChange();
    config()->set('permission-manifest.drift', 'restore');

    [, $output] = runPlan();

    expect($output)->toContain('! drift  posts-edit             (revoked in the UI, apply restores it)');
});

it('marks roles that apply will create', function () {
    configureManifest(['posts-view'], ['editor' => ['posts-view']]);

    [$code, $output] = runPlan();

    expect($code)->toBe(2)
        ->and($output)->toContain("  + editor (new role)\n    ~ grant  posts-view")
        ->and($output)->toContain('Plan: 1 permission to create, 1 role to create, 1 grant.');
});

it('exits with 0 when the database matches the manifest', function () {
    configureManifest([], []);

    [$code, $output] = runPlan();

    expect($code)->toBe(0)
        ->and($output)->toBe("No changes. The database matches the manifest.\n");
});

it('lists UI grants but exits with 0 when they are the only difference', function () {
    Role::findOrCreate('editor', 'web');
    Permission::findOrCreate('reports-view', 'web');
    Role::findByName('editor', 'web')->givePermissionTo('reports-view');
    configureManifest([], ['editor' => []]);

    [$code, $output] = runPlan();

    expect($code)->toBe(0)
        ->and($output)->toContain('= keep   reports-view')
        ->and($output)->toContain('No changes. The database matches the manifest.');
});

it('exits with 1 and explains an invalid manifest', function () {
    configureManifest(['posts-view'], ['editor' => ['posts-publish']]);

    [$code, $output] = runPlan();

    expect($code)->toBe(1)
        ->and($output)->toContain('Role [editor] grants [posts-publish], which is not in the permissions list.');
});

it('changes nothing in the database', function () {
    editorWithEveryKindOfChange();

    runPlan();

    expect(Permission::where('name', 'posts-delete')->exists())->toBeFalse()
        ->and(Role::findByName('editor', 'web')->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['posts-archive', 'posts-view', 'reports-view']);
});
