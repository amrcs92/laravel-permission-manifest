<?php

namespace Amrcs92\PermissionManifest\Planning;

use Amrcs92\PermissionManifest\Manifest;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

/**
 * Compares three things: the manifest, the database, and the grants the
 * last apply made (the state table). Reads only; never writes.
 */
class Planner
{
    public function __construct(
        private readonly PermissionRegistrar $registrar,
        private readonly ConnectionInterface $db,
        private readonly Config $config,
    ) {}

    public function plan(Manifest $manifest): Plan
    {
        $guard = $manifest->guard;

        $existingPermissions = $this->registrar->getPermissionClass()::query()
            ->where('guard_name', $guard)
            ->pluck('name')
            ->all();

        $existingRoles = $this->registrar->getRoleClass()::query()
            ->where('guard_name', $guard)
            ->with('permissions')
            ->get()
            ->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->all()])
            ->all();

        $applied = $this->db->table($this->config->get('permission-manifest.table', 'permission_manifest_state'))
            ->where('guard_name', $guard)
            ->get(['role_name', 'permission_name'])
            ->groupBy('role_name')
            ->map(fn ($rows) => $rows->pluck('permission_name')->all())
            ->all();

        $allPermissions = array_values(array_unique([...$manifest->permissions, ...$existingPermissions]));

        $roleNames = array_unique([...array_keys($manifest->roles), ...array_keys($applied)]);
        $roles = [];

        foreach ($roleNames as $name) {
            $exists = array_key_exists($name, $existingRoles);

            // Removed from the manifest and deleted in the UI: nothing to do.
            if (! $exists && ! isset($manifest->roles[$name])) {
                continue;
            }

            $role = $this->planRole(
                name: $name,
                wanted: $this->wanted($manifest->roles[$name] ?? [], $allPermissions),
                wildcard: ($manifest->roles[$name] ?? null) === Manifest::WILDCARD,
                current: $existingRoles[$name] ?? [],
                // A role deleted in the UI comes back with all of its grants,
                // so the old state no longer says anything about it.
                applied: $exists ? ($applied[$name] ?? []) : [],
            );

            if (! $role->isEmpty()) {
                $roles[$name] = $role;
            }
        }

        return new Plan(
            guard: $guard,
            permissionsToCreate: self::sorted(array_diff($manifest->permissions, $existingPermissions)),
            rolesToCreate: self::sorted(array_diff(array_keys($manifest->roles), array_keys($existingRoles))),
            roles: $roles,
            restoresDrift: $manifest->restoresDrift(),
        );
    }

    /**
     * @param  list<string>  $wanted  what the manifest grants the role
     * @param  list<string>  $current  what the role has in the database
     * @param  list<string>  $applied  what the last apply granted it
     */
    private function planRole(string $name, array $wanted, bool $wildcard, array $current, array $applied): RolePlan
    {
        $missing = array_diff($wanted, $current);

        // A wildcard role always gets everything, so a revocation in the
        // UI is granted again rather than reported.
        $drift = $wildcard ? [] : array_intersect($missing, $applied);

        return new RolePlan(
            name: $name,
            grant: self::sorted(array_diff($missing, $drift)),
            revoke: self::sorted(array_intersect(array_diff($applied, $wanted), $current)),
            drift: self::sorted($drift),
            keep: self::sorted(array_diff($current, $wanted, $applied)),
        );
    }

    /**
     * @param  list<string>|'*'  $grants
     * @param  list<string>  $allPermissions
     * @return list<string>
     */
    private function wanted(array|string $grants, array $allPermissions): array
    {
        return $grants === Manifest::WILDCARD ? $allPermissions : $grants;
    }

    /**
     * @param  array<string>  $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }
}
