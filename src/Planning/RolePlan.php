<?php

namespace Amrcs92\PermissionManifest\Planning;

/**
 * What apply would do to one role. Every list is sorted by name.
 */
final class RolePlan
{
    /**
     * @param  list<string>  $grant  in the manifest, not granted yet: apply grants them
     * @param  list<string>  $revoke  removed from the manifest since the last apply: apply revokes them
     * @param  list<string>  $drift  manifest grants an admin revoked in the UI
     * @param  list<string>  $keep  granted in the UI and never managed: left alone
     */
    public function __construct(
        public readonly string $name,
        public readonly array $grant = [],
        public readonly array $revoke = [],
        public readonly array $drift = [],
        public readonly array $keep = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->grant === [] && $this->revoke === [] && $this->drift === [] && $this->keep === [];
    }
}
