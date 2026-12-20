<?php

namespace Amrcs92\PermissionManifest\Scanning;

/**
 * One place that checks a permission by name.
 */
final class Usage
{
    /**
     * @param  string  $location  "GET /posts (posts.index)" or "/abs/path/view.blade.php:12"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $location,
    ) {}
}
