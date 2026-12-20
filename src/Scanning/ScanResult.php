<?php

namespace Amrcs92\PermissionManifest\Scanning;

final class ScanResult
{
    /**
     * @param  array<string, list<string>>  $undefined  used but not in the manifest: name => locations, sorted by name
     * @param  list<string>  $unused  in the manifest, not found in routes or Blade, sorted
     * @param  list<string>  $skipped  "file:line" of checks whose name is not a string literal
     */
    public function __construct(
        public readonly array $undefined,
        public readonly array $unused,
        public readonly array $skipped,
    ) {}
}
