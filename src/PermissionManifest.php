<?php

namespace Amrcs92\PermissionManifest;

use Amrcs92\PermissionManifest\Exceptions\LockedPermissionException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;

/**
 * Locking of manifest permissions. Reads the config on every call, so a
 * changed manifest takes effect without re-registering anything.
 */
class PermissionManifest
{
    public function __construct(private readonly Config $config) {}

    /**
     * Whether this permission is in the manifest and locked against renaming
     * and deleting. Use it to show a "System" or "Locked" badge in admin UIs.
     */
    public function isLocked(string $name, ?string $guard = null): bool
    {
        $config = $this->config->get('permission-manifest', []);

        return ($config['lock_manifest_permissions'] ?? false)
            && ($guard ?? $config['guard'] ?? 'web') === ($config['guard'] ?? 'web')
            && in_array($name, (array) ($config['permissions'] ?? []), true);
    }

    /**
     * Listener for the permission model's "updating" event.
     *
     * @throws LockedPermissionException
     */
    public function guardUpdate(Model $permission): void
    {
        if ($permission->isDirty(['name', 'guard_name'])
            && $this->isLocked($permission->getOriginal('name'), $permission->getOriginal('guard_name'))) {
            throw LockedPermissionException::renaming($permission->getOriginal('name'));
        }
    }

    /**
     * Listener for the permission model's "deleting" event.
     *
     * @throws LockedPermissionException
     */
    public function guardDelete(Model $permission): void
    {
        if ($this->isLocked($permission->getOriginal('name'), $permission->getOriginal('guard_name'))) {
            throw LockedPermissionException::deleting($permission->getOriginal('name'));
        }
    }
}
