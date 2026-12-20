<?php

namespace Amrcs92\PermissionManifest\Exceptions;

use RuntimeException;

class LockedPermissionException extends RuntimeException
{
    public static function renaming(string $name): self
    {
        return new self("Permission [{$name}] is in the permission manifest and cannot be renamed. Change config/permission-manifest.php instead.");
    }

    public static function deleting(string $name): self
    {
        return new self("Permission [{$name}] is in the permission manifest and cannot be deleted. Change config/permission-manifest.php instead.");
    }
}
