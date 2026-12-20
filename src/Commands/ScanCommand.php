<?php

namespace Amrcs92\PermissionManifest\Commands;

use Amrcs92\PermissionManifest\Commands\Concerns\PrintsPlans;
use Amrcs92\PermissionManifest\Scanning\Scanner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ScanCommand extends Command
{
    use PrintsPlans;

    /** Exit code when a route or view checks a permission the manifest doesn't define. */
    public const int UNDEFINED = 2;

    protected $signature = 'permission-manifest:scan';

    protected $description = 'Find permissions used in routes and Blade that are not in the manifest, and manifest permissions nothing uses';

    public function handle(Scanner $scanner): int
    {
        if (! $manifest = $this->loadManifest()) {
            return self::FAILURE;
        }

        $result = $scanner->scan($manifest);

        if ($result->undefined !== []) {
            $this->line('Used but not in the manifest');

            foreach ($result->undefined as $name => $locations) {
                $this->line("  <fg=red>{$name}</>");

                foreach ($locations as $location) {
                    $this->line('    <fg=gray>'.$this->relative($location).'</>');
                }
            }

            $this->newLine();
        }

        if ($result->unused !== []) {
            $this->line('In the manifest but not found in routes or Blade');

            foreach ($result->unused as $name) {
                $this->line("  <fg=yellow>{$name}</>");
            }

            $this->newLine();
        }

        if ($result->skipped !== []) {
            $count = count($result->skipped);
            $this->line("Skipped {$count} ".Str::plural('check', $count).' with a name that is not a string:');

            foreach ($result->skipped as $location) {
                $this->line('  <fg=gray>'.$this->relative($location).'</>');
            }

            $this->newLine();
        }

        if ($result->undefined === []) {
            $this->info('Every permission used in routes and Blade is in the manifest.');

            return self::SUCCESS;
        }

        $this->line('Scan: '.implode(', ', array_filter([
            count($result->undefined).' used but not in the manifest',
            $result->unused ? count($result->unused).' not found' : null,
        ])).'.');

        return self::UNDEFINED;
    }

    /**
     * File locations relative to the project, with forward slashes.
     */
    private function relative(string $location): string
    {
        $base = rtrim(str_replace('\\', '/', $this->laravel->basePath()), '/').'/';

        return str_starts_with($location, $base) ? substr($location, strlen($base)) : $location;
    }
}
