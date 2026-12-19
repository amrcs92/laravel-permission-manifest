<?php

use Amrcs92\PermissionManifest\Exceptions\InvalidManifestException;
use Amrcs92\PermissionManifest\Manifest;

function manifestConfig(array $overrides = []): array
{
    return array_merge([
        'guard' => 'web',
        'permissions' => ['posts-view', 'posts-edit'],
        'roles' => [
            'admin' => '*',
            'editor' => ['posts-view'],
        ],
        'drift' => 'report',
    ], $overrides);
}

it('loads permissions, roles, guard and drift strategy from config', function () {
    $manifest = Manifest::fromConfig(manifestConfig());

    expect($manifest->guard)->toBe('web')
        ->and($manifest->permissions)->toBe(['posts-view', 'posts-edit'])
        ->and($manifest->roles)->toBe(['admin' => '*', 'editor' => ['posts-view']])
        ->and($manifest->restoresDrift())->toBeFalse();
});

it('restores drift when configured to', function () {
    expect(Manifest::fromConfig(manifestConfig(['drift' => 'restore']))->restoresDrift())->toBeTrue();
});

it('removes duplicate permission names', function () {
    $manifest = Manifest::fromConfig(manifestConfig([
        'permissions' => ['posts-view', 'posts-view'],
        'roles' => ['editor' => ['posts-view', 'posts-view']],
    ]));

    expect($manifest->permissions)->toBe(['posts-view'])
        ->and($manifest->roles['editor'])->toBe(['posts-view']);
});

it('rejects a role grant that is not a declared permission', function () {
    Manifest::fromConfig(manifestConfig([
        'roles' => ['editor' => ['posts-view', 'posts-publish']],
    ]));
})->throws(InvalidManifestException::class, 'Role [editor] grants [posts-publish], which is not in the permissions list.');

it('rejects an unknown drift strategy', function () {
    Manifest::fromConfig(manifestConfig(['drift' => 'ignore']));
})->throws(InvalidManifestException::class, "The drift strategy must be 'report' or 'restore', got [ignore].");

it('rejects a permission name that is not a non-empty string', function (mixed $name) {
    Manifest::fromConfig(manifestConfig(['permissions' => ['posts-view', $name]]));
})->with([
    'empty string' => '',
    'integer' => 5,
    'array' => [['nested']],
])->throws(InvalidManifestException::class, 'Permission names must be non-empty strings.');

it('rejects role grants that are neither a list nor a wildcard', function () {
    Manifest::fromConfig(manifestConfig(['roles' => ['editor' => 'posts-view']]));
})->throws(InvalidManifestException::class, "Role [editor] must list its permissions or use '*'.");

it('rejects a role without a name', function () {
    Manifest::fromConfig(manifestConfig(['roles' => [['posts-view']]]));
})->throws(InvalidManifestException::class, 'Role names must be non-empty strings.');

it('rejects an empty guard', function () {
    Manifest::fromConfig(manifestConfig(['guard' => '']));
})->throws(InvalidManifestException::class, 'The guard must be a non-empty string.');
