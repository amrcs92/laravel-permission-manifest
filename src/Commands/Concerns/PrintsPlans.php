<?php

namespace Amrcs92\PermissionManifest\Commands\Concerns;

use Amrcs92\PermissionManifest\Exceptions\InvalidManifestException;
use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Planning\Plan;
use Amrcs92\PermissionManifest\Planning\RolePlan;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Shared by the plan and apply commands.
 *
 * @mixin Command
 */
trait PrintsPlans
{
    /**
     * The manifest from config, or null after printing why it is invalid.
     */
    protected function loadManifest(): ?Manifest
    {
        try {
            return Manifest::fromConfig($this->laravel['config']->get('permission-manifest', []));
        } catch (InvalidManifestException $e) {
            $this->error($e->getMessage());

            return null;
        }
    }

    /**
     * Prints the permissions and roles sections, each followed by a blank line.
     */
    protected function printPlan(Plan $plan): void
    {
        $blocks = array_filter([
            $this->permissionLines($plan),
            $this->roleLines($plan),
        ]);

        foreach ($blocks as $lines) {
            foreach ($lines as $line) {
                $this->line($line);
            }
            $this->newLine();
        }
    }

    protected function planSummary(Plan $plan): string
    {
        $counts = $plan->counts();

        $parts = array_filter([
            $counts['permissions'] ? $counts['permissions'].' '.Str::plural('permission', $counts['permissions']).' to create' : null,
            $counts['roles'] ? $counts['roles'].' '.Str::plural('role', $counts['roles']).' to create' : null,
            $counts['grants'] ? $counts['grants'].' '.Str::plural('grant', $counts['grants']) : null,
            $counts['revokes'] ? $counts['revokes'].' '.Str::plural('revoke', $counts['revokes']) : null,
            $counts['drift'] ? $counts['drift'].' drift' : null,
        ]);

        return 'Plan: '.implode(', ', $parts).'.';
    }

    /**
     * @return list<string>
     */
    private function permissionLines(Plan $plan): array
    {
        if ($plan->permissionsToCreate === []) {
            return [];
        }

        return [
            'Permissions',
            ...array_map(fn (string $name) => "  <fg=green>+ {$name}</>", $plan->permissionsToCreate),
        ];
    }

    /**
     * @return list<string>
     */
    private function roleLines(Plan $plan): array
    {
        if ($plan->roles === []) {
            return [];
        }

        $lines = ['Roles'];

        foreach ($plan->roles as $role) {
            $lines[] = in_array($role->name, $plan->rolesToCreate, true)
                ? "  <fg=green>+ {$role->name}</> (new role)"
                : "  {$role->name}";

            array_push($lines, ...$this->changeLines($role, $plan->restoresDrift));
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function changeLines(RolePlan $role, bool $restoresDrift): array
    {
        $width = max(22, ...array_map('strlen', [...$role->grant, ...$role->revoke, ...$role->drift, ...$role->keep])) + 1;

        $line = fn (string $mark, string $color, string $name, ?string $note = null) => $note === null
            ? "    <fg={$color}>{$mark}</> {$name}"
            : "    <fg={$color}>{$mark}</> ".str_pad($name, $width)."<fg=gray>({$note})</>";

        return [
            ...array_map(fn ($name) => $line('~ grant ', 'green', $name), $role->grant),
            ...array_map(fn ($name) => $line('- revoke', 'red', $name, 'removed from manifest'), $role->revoke),
            ...array_map(fn ($name) => $line('! drift ', 'yellow', $name, $restoresDrift
                ? 'revoked in the UI, apply restores it'
                : 'manifest grant revoked in the UI'), $role->drift),
            ...array_map(fn ($name) => $line('= keep  ', 'gray', $name, 'granted in the UI, not managed'), $role->keep),
        ];
    }
}
