<?php

namespace Amrcs92\PermissionManifest\Applying;

use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Planning\Plan;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

/**
 * Carries out a Plan, then records which grants the manifest now owns.
 * Everything runs in one transaction: a failure changes nothing.
 */
class Applier
{
    public function __construct(
        private readonly Planner $planner,
        private readonly PermissionRegistrar $registrar,
        private readonly ConnectionInterface $db,
        private readonly Config $config,
    ) {}

    public function apply(Manifest $manifest): Plan
    {
        return $this->db->transaction(function () use ($manifest) {
            $plan = $this->planner->plan($manifest);

            $this->createPermissions($plan);
            $this->createRoles($plan);
            $this->changeGrants($plan);
            $this->recordState($manifest);

            return $plan;
        });
    }

    private function createPermissions(Plan $plan): void
    {
        foreach ($plan->permissionsToCreate as $name) {
            $this->registrar->getPermissionClass()::create(['name' => $name, 'guard_name' => $plan->guard]);
        }
    }

    private function createRoles(Plan $plan): void
    {
        foreach ($plan->rolesToCreate as $name) {
            $this->registrar->getRoleClass()::create(['name' => $name, 'guard_name' => $plan->guard]);
        }
    }

    private function changeGrants(Plan $plan): void
    {
        foreach ($plan->roles as $rolePlan) {
            $grant = $plan->restoresDrift ? [...$rolePlan->grant, ...$rolePlan->drift] : $rolePlan->grant;

            if ($grant === [] && $rolePlan->revoke === []) {
                continue;
            }

            $role = $this->registrar->getRoleClass()::findByName($rolePlan->name, $plan->guard);

            if ($grant !== []) {
                $role->givePermissionTo($grant);
            }

            foreach ($rolePlan->revoke as $permission) {
                $role->revokePermissionTo($permission);
            }
        }
    }

    /**
     * The manifest owns every grant it wants that the role now has. With
     * 'drift' => 'report' it also keeps owning grants an admin revoked, so
     * they stay reported instead of being granted again as new.
     */
    private function recordState(Manifest $manifest): void
    {
        $guard = $manifest->guard;
        $state = fn () => $this->db
            ->table($this->config->get('permission-manifest.table', 'permission_manifest_state'))
            ->where('guard_name', $guard);

        // Grants are keyed "role\0permission"; the values are [role, permission].
        $previous = $state()->get(['role_name', 'permission_name'])
            ->mapWithKeys(fn ($row) => [$row->role_name."\0".$row->permission_name => [$row->role_name, $row->permission_name]])
            ->all();

        $owned = [];

        foreach ($this->manifestRoles($manifest) as $role => [$wanted, $current]) {
            foreach ($wanted as $permission) {
                $key = $role."\0".$permission;

                if (isset($current[$permission]) || isset($previous[$key])) {
                    $owned[$key] = [$role, $permission];
                }
            }
        }

        foreach (array_diff_key($previous, $owned) as [$role, $permission]) {
            $state()->where(['role_name' => $role, 'permission_name' => $permission])->delete();
        }

        $now = Carbon::now();
        $new = array_map(fn (array $grant) => [
            'role_name' => $grant[0],
            'permission_name' => $grant[1],
            'guard_name' => $guard,
            'applied_at' => $now,
        ], array_values(array_diff_key($owned, $previous)));

        if ($new !== []) {
            $state()->insert($new);
        }
    }

    /**
     * The manifest roles that exist, with what each wants and has now.
     *
     * @return array<string, array{0: list<string>, 1: array<string, true>}>
     */
    private function manifestRoles(Manifest $manifest): array
    {
        $allPermissions = $this->registrar->getPermissionClass()::query()
            ->where('guard_name', $manifest->guard)
            ->pluck('name')
            ->all();

        return $this->registrar->getRoleClass()::query()
            ->where('guard_name', $manifest->guard)
            ->whereIn('name', array_keys($manifest->roles))
            ->with('permissions')
            ->get()
            ->mapWithKeys(fn ($role) => [$role->name => [
                $manifest->roles[$role->name] === Manifest::WILDCARD ? $allPermissions : $manifest->roles[$role->name],
                array_fill_keys($role->permissions->pluck('name')->all(), true),
            ]])
            ->all();
    }
}
