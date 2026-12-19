<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function manifestConfigIs(array $permissions, array $roles, string $drift = 'report'): void
{
    config()->set('permission-manifest.permissions', $permissions);
    config()->set('permission-manifest.roles', $roles);
    config()->set('permission-manifest.drift', $drift);
}

function runApply(array $options = []): array
{
    $code = Artisan::call('permission-manifest:apply', $options);

    return [$code, str_replace("\r\n", "\n", Artisan::output())];
}

/** editor lost posts-edit in the UI; the manifest still grants it. */
function editorWithDrift(): void
{
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);
}

it('applies the plan with --force and summarizes what it did', function () {
    roleWith('editor', ['posts-view', 'posts-archive']);
    lastApplied('editor', ['posts-view', 'posts-archive']);
    manifestConfigIs(['posts-view', 'posts-archive', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit'], 'viewer' => ['posts-view']]);

    [$code, $output] = runApply(['--force' => true]);

    expect($code)->toBe(0)
        ->and($output)->toContain('~ grant  posts-edit')
        ->and($output)->toContain('Plan: 1 permission to create, 1 role to create, 2 grants, 1 revoke.')
        ->and($output)->toContain('Applied: 1 permission created, 1 role created, 2 grants, 1 revoke.')
        ->and(Role::findByName('editor', 'web')->permissions->pluck('name')->sort()->values()->all())->toBe(['posts-edit', 'posts-view'])
        ->and(Role::findByName('viewer', 'web')->hasPermissionTo('posts-view'))->toBeTrue();
});

it('asks for confirmation and applies when the answer is yes', function () {
    manifestConfigIs(['posts-view'], ['editor' => ['posts-view']]);

    $this->artisan('permission-manifest:apply')
        ->expectsConfirmation('Apply these changes?', 'yes')
        ->expectsOutputToContain('Applied: 1 permission created, 1 role created, 1 grant.')
        ->assertExitCode(0);

    expect(Role::findByName('editor', 'web')->hasPermissionTo('posts-view'))->toBeTrue();
});

it('changes nothing when the answer is no', function () {
    manifestConfigIs(['posts-view'], ['editor' => ['posts-view']]);

    $this->artisan('permission-manifest:apply')
        ->expectsConfirmation('Apply these changes?', 'no')
        ->expectsOutputToContain('Cancelled. Nothing was changed.')
        ->assertExitCode(1);

    expect(Permission::count())->toBe(0)
        ->and(DB::table('permission_manifest_state')->count())->toBe(0);
});

it('refuses to apply without --force when it cannot ask', function () {
    manifestConfigIs(['posts-view'], []);

    [$code, $output] = runApply(['--no-interaction' => true]);

    expect($code)->toBe(1)
        ->and($output)->toContain('Use --force to apply without asking.')
        ->and(Permission::count())->toBe(0);
});

it('does not ask when there is nothing to change, but still records ownership', function () {
    roleWith('editor', ['posts-view']);
    manifestConfigIs(['posts-view'], ['editor' => ['posts-view']]);

    [$code, $output] = runApply(['--no-interaction' => true]);

    expect($code)->toBe(0)
        ->and($output)->toContain('No changes. The database matches the manifest.')
        ->and(DB::table('permission_manifest_state')->pluck('permission_name')->all())->toBe(['posts-view']);
});

it('leaves reported drift alone without asking and says how to resolve it', function () {
    editorWithDrift();
    manifestConfigIs(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]);

    [$code, $output] = runApply(['--no-interaction' => true]);

    expect($code)->toBe(0)
        ->and($output)->toContain('! drift  posts-edit')
        ->and($output)->toContain("1 drifted grant left revoked. Grant it again in the UI, remove it from the manifest, or set 'drift' => 'restore'.")
        ->and(Role::findByName('editor', 'web')->hasPermissionTo('posts-edit'))->toBeFalse();
});

it('restores drift when the drift strategy is restore', function () {
    editorWithDrift();
    manifestConfigIs(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']], 'restore');

    [$code, $output] = runApply(['--force' => true]);

    expect($code)->toBe(0)
        ->and($output)->toContain('Applied: 1 drift restored.')
        ->and(Role::findByName('editor', 'web')->hasPermissionTo('posts-edit'))->toBeTrue();
});

it('exits with 1 and changes nothing when the manifest is invalid', function () {
    manifestConfigIs(['posts-view'], ['editor' => ['posts-publish']]);

    [$code, $output] = runApply(['--force' => true]);

    expect($code)->toBe(1)
        ->and($output)->toContain('Role [editor] grants [posts-publish], which is not in the permissions list.')
        ->and(Permission::count())->toBe(0);
});
