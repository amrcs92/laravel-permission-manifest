<?php

namespace Amrcs92\PermissionManifest;

use Illuminate\Support\ServiceProvider;

class PermissionManifestServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/permission-manifest.php', 'permission-manifest');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            Commands\PlanCommand::class,
            Commands\ApplyCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/../config/permission-manifest.php' => config_path('permission-manifest.php'),
        ], 'permission-manifest-config');

        $this->publishesMigrations([
            __DIR__.'/../database/migrations/create_permission_manifest_state_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_permission_manifest_state_table.php'),
        ], 'permission-manifest-migrations');
    }
}
