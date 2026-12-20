<?php

namespace Amrcs92\PermissionManifest\Scanning;

final class BladeScanResult
{
    /**
     * @param  list<Usage>  $usages
     * @param  list<string>  $skipped  "file:line" of checks whose name is not a string literal
     */
    public function __construct(
        public readonly array $usages,
        public readonly array $skipped,
    ) {}
}
