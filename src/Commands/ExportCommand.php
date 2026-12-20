<?php

namespace Amrcs92\PermissionManifest\Commands;

use Amrcs92\PermissionManifest\Exporting\ManifestExporter;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class ExportCommand extends Command
{
    protected $signature = 'permission-manifest:export
                            {--path= : Where to write the manifest (default: config/permission-manifest.php)}
                            {--force : Overwrite the file if it exists}';

    protected $description = 'Write a permission manifest from the roles and permissions in the database';

    public function handle(ManifestExporter $exporter, Filesystem $files): int
    {
        $path = $this->path();

        if ($files->exists($path) && ! $this->option('force')) {
            $this->error("{$this->display($path)} already exists. Use --force to overwrite it.");

            return self::FAILURE;
        }

        $data = $exporter->read();

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $exporter->render($data));

        $this->info(sprintf(
            'Wrote %d %s and %d %s to %s.',
            count($data['permissions']),
            Str::plural('permission', count($data['permissions'])),
            count($data['roles']),
            Str::plural('role', count($data['roles'])),
            $this->display($path),
        ));

        foreach ($data['roles'] as $role => $grants) {
            if ($grants !== [] && count($grants) === count($data['permissions'])) {
                $this->line("Role [{$role}] has every permission. Change it to '*' if it should also get permissions added later.");
            }
        }

        $this->line('Check it with: php artisan permission-manifest:plan');

        return self::SUCCESS;
    }

    /**
     * The path relative to the project when it is inside it.
     */
    private function display(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $this->laravel->basePath()), '/').'/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    private function path(): string
    {
        $path = $this->option('path');

        if (! $path) {
            return config_path('permission-manifest.php');
        }

        return preg_match('#^([a-zA-Z]:)?[\\\\/]#', $path) ? $path : base_path($path);
    }
}
