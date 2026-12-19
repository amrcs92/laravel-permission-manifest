<?php

namespace Amrcs92\PermissionManifest\Planning;

/**
 * The difference between the manifest and the database. Holds data only:
 * the plan command prints it and the apply command carries it out.
 */
final class Plan
{
    /**
     * @param  list<string>  $permissionsToCreate
     * @param  list<string>  $rolesToCreate
     * @param  array<string, RolePlan>  $roles  only roles with something to show
     */
    public function __construct(
        public readonly string $guard,
        public readonly array $permissionsToCreate,
        public readonly array $rolesToCreate,
        public readonly array $roles,
        public readonly bool $restoresDrift,
    ) {}

    public function role(string $name): RolePlan
    {
        return $this->roles[$name] ?? new RolePlan($name);
    }

    /**
     * @return array{permissions: int, roles: int, grants: int, revokes: int, drift: int}
     */
    public function counts(): array
    {
        $count = fn (string $list) => array_sum(array_map(fn (RolePlan $role) => count($role->{$list}), $this->roles));

        return [
            'permissions' => count($this->permissionsToCreate),
            'roles' => count($this->rolesToCreate),
            'grants' => $count('grant'),
            'revokes' => $count('revoke'),
            'drift' => $count('drift'),
        ];
    }

    /**
     * Grants made in the UI ("keep") are not changes.
     */
    public function hasChanges(): bool
    {
        return array_sum($this->counts()) > 0;
    }

    /**
     * Whether apply would change roles or permissions. Drift counts only
     * when it gets restored; with 'report' apply leaves it as it is.
     */
    public function hasChangesToApply(): bool
    {
        $counts = $this->counts();

        return $counts['permissions'] + $counts['roles'] + $counts['grants'] + $counts['revokes'] > 0
            || ($this->restoresDrift && $counts['drift'] > 0);
    }
}
