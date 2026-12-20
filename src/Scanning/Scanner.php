<?php

namespace Amrcs92\PermissionManifest\Scanning;

use Amrcs92\PermissionManifest\Manifest;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Compares the permission names used in routes and Blade with the manifest.
 */
class Scanner
{
    public function __construct(
        private readonly RouteScanner $routes,
        private readonly BladeScanner $blade,
        private readonly Gate $gate,
        private readonly Config $config,
    ) {}

    public function scan(Manifest $manifest): ScanResult
    {
        $blade = $this->blade->scan($this->viewPaths());

        $used = [];

        foreach ([...$this->routes->scan(), ...$blade->usages] as $usage) {
            $used[$usage->name][] = $usage->location;
        }

        // Gate::define() abilities and the ignore list are not permissions.
        $ignored = [
            ...array_keys($this->gate->abilities()),
            ...(array) $this->config->get('permission-manifest.scan.ignore', []),
        ];

        $undefined = array_diff_key($used, array_flip([...$manifest->permissions, ...$ignored]));
        ksort($undefined, SORT_STRING);

        $unused = array_values(array_diff($manifest->permissions, array_keys($used)));
        sort($unused, SORT_STRING);

        return new ScanResult(
            undefined: array_map(fn (array $locations) => array_values(array_unique($locations)), $undefined),
            unused: $unused,
            skipped: $blade->skipped,
        );
    }

    /**
     * @return list<string>
     */
    private function viewPaths(): array
    {
        return (array) ($this->config->get('permission-manifest.scan.views') ?? [resource_path('views')]);
    }
}
