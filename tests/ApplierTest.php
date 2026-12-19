<?php

use Amrcs92\PermissionManifest\Applying\Applier;
use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function apply(Manifest $manifest)
{
    return app(Applier::class)->apply($manifest);
}

/** @return list<string> */
function grantsOf(string $role, string $guard = 'web'): array
{
    return Role::findByName($role, $guard)->permissions()->pluck('name')->sort()->values()->all();
}

/** @return list<string> */
function stateOf(string $role, string $guard = 'web'): array
{
    return DB::table('permission_manifest_state')
        ->where(['role_name' => $role, 'guard_name' => $guard])
        ->orderBy('permission_name')
        ->pluck('permission_name')
        ->all();
}

it('creates missing permissions and roles with their grants', function () {
    apply(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view']]));

    expect(Permission::where('guard_name', 'web')->pluck('name')->sort()->values()->all())->toBe(['posts-edit', 'posts-view'])
        ->and(grantsOf('editor'))->toBe(['posts-view'])
        ->and(stateOf('editor'))->toBe(['posts-view']);
});

it('grants a permission added to the manifest', function () {
    roleWith('editor', ['posts-view']);
    lastApplied('editor', ['posts-view']);

    apply(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]));

    expect(grantsOf('editor'))->toBe(['posts-edit', 'posts-view'])
        ->and(stateOf('editor'))->toBe(['posts-edit', 'posts-view']);
});

it('revokes a grant removed from the manifest and forgets it', function () {
    roleWith('editor', ['posts-view', 'posts-archive']);
    lastApplied('editor', ['posts-view', 'posts-archive']);

    apply(manifest(['posts-view', 'posts-archive'], ['editor' => ['posts-view']]));

    expect(grantsOf('editor'))->toBe(['posts-view'])
        ->and(stateOf('editor'))->toBe(['posts-view']);
});

it('leaves grants made in the UI alone and does not take ownership of them', function () {
    roleWith('editor', ['posts-view', 'reports-view']);
    lastApplied('editor', ['posts-view']);

    apply(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect(grantsOf('editor'))->toBe(['posts-view', 'reports-view'])
        ->and(stateOf('editor'))->toBe(['posts-view']);
});

it('leaves drift revoked and keeps reporting it when the drift strategy is report', function () {
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);
    $manifest = manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]);

    apply($manifest);

    expect(grantsOf('editor'))->toBe(['posts-view'])
        ->and(stateOf('editor'))->toBe(['posts-edit', 'posts-view'])
        ->and(app(Planner::class)->plan($manifest)->role('editor')->drift)->toBe(['posts-edit']);
});

it('grants drift again when the drift strategy is restore', function () {
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);

    apply(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']], 'restore'));

    expect(grantsOf('editor'))->toBe(['posts-edit', 'posts-view'])
        ->and(stateOf('editor'))->toBe(['posts-edit', 'posts-view']);
});

it('gives a wildcard role every permission, including ones made in the UI', function () {
    roleWith('admin');
    Permission::findOrCreate('reports-export', 'web');

    apply(manifest(['posts-view'], ['admin' => '*']));

    expect(grantsOf('admin'))->toBe(['posts-view', 'reports-export'])
        ->and(stateOf('admin'))->toBe(['posts-view', 'reports-export']);
});

it('takes ownership of manifest grants the role already had', function () {
    roleWith('editor', ['posts-view']);

    apply(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect(stateOf('editor'))->toBe(['posts-view']);
});

it('forgets a removed grant that an admin already revoked', function () {
    roleWith('editor', ['posts-view']);
    Permission::findOrCreate('posts-archive', 'web');
    lastApplied('editor', ['posts-view', 'posts-archive']);

    apply(manifest(['posts-view', 'posts-archive'], ['editor' => ['posts-view']]));

    expect(stateOf('editor'))->toBe(['posts-view']);
});

it('revokes the managed grants of a role removed from the manifest and keeps the role', function () {
    roleWith('editor', ['posts-view', 'reports-view']);
    lastApplied('editor', ['posts-view']);

    apply(manifest(['posts-view'], []));

    expect(grantsOf('editor'))->toBe(['reports-view'])
        ->and(stateOf('editor'))->toBe([]);
});

it('forgets the state of a role that was deleted and removed from the manifest', function () {
    lastApplied('editor', ['posts-view']);

    apply(manifest(['posts-view'], []));

    expect(stateOf('editor'))->toBe([]);
});

it('does not touch roles, grants or state of other guards', function () {
    roleWith('editor', ['posts-view', 'posts-archive'], 'api');
    lastApplied('editor', ['posts-archive'], 'api');

    apply(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect(grantsOf('editor', 'api'))->toBe(['posts-archive', 'posts-view'])
        ->and(stateOf('editor', 'api'))->toBe(['posts-archive']);
});

it('keeps the original applied_at of grants it already owned', function () {
    roleWith('editor', ['posts-view']);
    lastApplied('editor', ['posts-view']);
    DB::table('permission_manifest_state')->update(['applied_at' => '2026-01-01 00:00:00']);

    apply(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]));

    $appliedAt = DB::table('permission_manifest_state')->pluck('applied_at', 'permission_name');
    expect(Carbon::parse($appliedAt['posts-view'])->toDateString())->toBe('2026-01-01')
        ->and(Carbon::parse($appliedAt['posts-edit'])->isToday())->toBeTrue();
});

it('leaves nothing to change, so a second apply is a no-op', function () {
    roleWith('editor', ['posts-view', 'posts-archive', 'reports-view']);
    Permission::findOrCreate('reports-export', 'web');
    lastApplied('editor', ['posts-view', 'posts-archive']);
    $manifest = manifest(
        ['posts-view', 'posts-edit', 'posts-archive'],
        ['editor' => ['posts-view', 'posts-edit'], 'admin' => '*'],
    );

    apply($manifest);

    expect(app(Planner::class)->plan($manifest)->hasChanges())->toBeFalse();
});

it('returns the plan it applied', function () {
    $plan = apply(manifest(['posts-view'], ['editor' => ['posts-view']]));

    expect($plan->permissionsToCreate)->toBe(['posts-view'])
        ->and($plan->rolesToCreate)->toBe(['editor'])
        ->and($plan->role('editor')->grant)->toBe(['posts-view']);
});

it('rolls everything back when a step fails', function () {
    roleWith('editor', ['posts-view']);
    // Reads still work; writing the state (the last step) fails.
    Schema::drop('permission_manifest_state');
    Schema::create('permission_manifest_state', function (Blueprint $table) {
        $table->string('role_name');
        $table->string('permission_name');
        $table->string('guard_name');
    });

    expect(fn () => apply(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']])))
        ->toThrow(Exception::class);

    expect(Permission::where('name', 'posts-edit')->exists())->toBeFalse()
        ->and(grantsOf('editor'))->toBe(['posts-view']);
});

it('knows whether a plan has changes to apply', function () {
    roleWith('editor', ['posts-view', 'posts-edit'])->revokePermissionTo('posts-edit');
    lastApplied('editor', ['posts-view', 'posts-edit']);

    $report = app(Planner::class)->plan(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']]));
    $restore = app(Planner::class)->plan(manifest(['posts-view', 'posts-edit'], ['editor' => ['posts-view', 'posts-edit']], 'restore'));

    expect($report->hasChanges())->toBeTrue()
        ->and($report->hasChangesToApply())->toBeFalse()
        ->and($restore->hasChangesToApply())->toBeTrue();
});
