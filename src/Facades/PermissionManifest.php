<?php

namespace Amrcs92\PermissionManifest\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool isLocked(string $name, ?string $guard = null)
 *
 * @see \Amrcs92\PermissionManifest\PermissionManifest
 */
class PermissionManifest extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Amrcs92\PermissionManifest\PermissionManifest::class;
    }
}
