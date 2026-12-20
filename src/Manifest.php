<?php

namespace Amrcs92\PermissionManifest;

use Amrcs92\PermissionManifest\Exceptions\InvalidManifestException;

/**
 * The validated contents of config/permission-manifest.php.
 */
final class Manifest
{
    public const string WILDCARD = '*';

    /**
     * @param  list<string>  $permissions
     * @param  array<string, list<string>|'*'>  $roles
     */
    public function __construct(
        public readonly string $guard,
        public readonly array $permissions,
        public readonly array $roles,
        public readonly string $drift = 'report',
    ) {}

    /**
     * @throws InvalidManifestException
     */
    public static function fromConfig(array $config): self
    {
        $guard = $config['guard'] ?? 'web';

        if (! is_string($guard) || $guard === '') {
            throw new InvalidManifestException('The guard must be a non-empty string.');
        }

        $drift = $config['drift'] ?? 'report';

        if (! in_array($drift, ['report', 'restore'], true)) {
            throw new InvalidManifestException(sprintf(
                "The drift strategy must be 'report' or 'restore', got [%s].",
                is_scalar($drift) ? $drift : get_debug_type($drift),
            ));
        }

        $permissions = self::names($config['permissions'] ?? []);
        $roles = [];

        foreach ($config['roles'] ?? [] as $role => $grants) {
            if (! is_string($role) || $role === '') {
                throw new InvalidManifestException('Role names must be non-empty strings.');
            }

            if ($grants === self::WILDCARD) {
                $roles[$role] = self::WILDCARD;

                continue;
            }

            if (! is_array($grants)) {
                throw new InvalidManifestException("Role [{$role}] must list its permissions or use '*'.");
            }

            $grants = self::names($grants);

            foreach ($grants as $permission) {
                if (! in_array($permission, $permissions, true)) {
                    throw new InvalidManifestException(
                        "Role [{$role}] grants [{$permission}], which is not in the permissions list."
                    );
                }
            }

            $roles[$role] = $grants;
        }

        return new self($guard, $permissions, $roles, $drift);
    }

    public function restoresDrift(): bool
    {
        return $this->drift === 'restore';
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $names): array
    {
        if (! is_array($names)) {
            throw new InvalidManifestException('Permission names must be non-empty strings.');
        }

        foreach ($names as $name) {
            if (! is_string($name) || $name === '') {
                throw new InvalidManifestException('Permission names must be non-empty strings.');
            }
        }

        return array_values(array_unique($names));
    }
}
