<?php

namespace Amrcs92\PermissionManifest;

use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

class PermissionManifestServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/permission-manifest.php', 'permission-manifest');

        $this->app->singleton(PermissionManifest::class);
    }

    public function boot(): void
    {
        $this->lockManifestPermissions();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            Commands\PlanCommand::class,
            Commands\ApplyCommand::class,
            Commands\ExportCommand::class,
            Commands\ScanCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/../config/permission-manifest.php' => config_path('permission-manifest.php'),
        ], 'permission-manifest-config');

        $this->publishesMigrations([
            __DIR__.'/../database/migrations/create_permission_manifest_state_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_permission_manifest_state_table.php'),
        ], 'permission-manifest-migrations');
    }

    /**
     * Model events catch renames and deletes from the UI, tinker or seeders.
     * Query-builder deletes (Permission::where(...)->delete()) skip them.
     */
    private function lockManifestPermissions(): void
    {
        $permissionClass = $this->app->make(PermissionRegistrar::class)->getPermissionClass();

        $permissionClass::updating(fn ($permission) => $this->app->make(PermissionManifest::class)->guardUpdate($permission));
        $permissionClass::deleting(fn ($permission) => $this->app->make(PermissionManifest::class)->guardDelete($permission));
    }
}
