<?php

namespace Amrcs92\PermissionManifest\Tests;

use Amrcs92\PermissionManifest\PermissionManifestServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
            PermissionManifestServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        $spatie = include __DIR__.'/../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub';
        $spatie->up();

        $state = include __DIR__.'/../database/migrations/create_permission_manifest_state_table.php.stub';
        $state->up();
    }
}
