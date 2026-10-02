<?php

use Illuminate\Support\Facades\Schema;

it('merges the package config', function () {
    expect(config('permission-manifest.guard'))->toBe('web')
        ->and(config('permission-manifest.drift'))->toBe('report')
        ->and(config('permission-manifest.lock_manifest_permissions'))->toBeTrue();
});

it('creates the state table next to the spatie tables', function () {
    expect(Schema::hasTable('permission_manifest_state'))->toBeTrue()
        ->and(Schema::hasTable('permissions'))->toBeTrue()
        ->and(Schema::hasTable('roles'))->toBeTrue();
});
