<?php

namespace Amrcs92\PermissionManifest\Commands;

use Amrcs92\PermissionManifest\Applying\Applier;
use Amrcs92\PermissionManifest\Commands\Concerns\PrintsPlans;
use Amrcs92\PermissionManifest\Planning\Plan;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ApplyCommand extends Command
{
    use PrintsPlans;

    protected $signature = 'permission-manifest:apply
                            {--force : Apply without asking for confirmation}';

    protected $description = 'Sync roles and permissions to the manifest, keeping grants made in the UI';

    public function handle(Planner $planner, Applier $applier): int
    {
        if (! $manifest = $this->loadManifest()) {
            return self::FAILURE;
        }

        $plan = $planner->plan($manifest);

        $this->printPlan($plan);

        // Nothing to change in roles or permissions. Apply anyway, without
        // asking: it only records which existing grants the manifest owns.
        if (! $plan->hasChangesToApply()) {
            $applier->apply($manifest);

            $plan->hasChanges()
                ? $this->line($this->planSummary($plan))
                : $this->info('No changes. The database matches the manifest.');

            $this->warnAboutDrift($plan);

            return self::SUCCESS;
        }

        $this->line($this->planSummary($plan));

        if (! $this->option('force') && ! $this->confirm('Apply these changes?')) {
            $this->warn('Cancelled. Nothing was changed.'.($this->input->isInteractive() ? '' : ' Use --force to apply without asking.'));

            return self::FAILURE;
        }

        $applied = $applier->apply($manifest);

        $this->info($this->appliedSummary($applied));
        $this->warnAboutDrift($applied);

        return self::SUCCESS;
    }

    private function appliedSummary(Plan $plan): string
    {
        $counts = $plan->counts();

        $parts = array_filter([
            $counts['permissions'] ? $counts['permissions'].' '.Str::plural('permission', $counts['permissions']).' created' : null,
            $counts['roles'] ? $counts['roles'].' '.Str::plural('role', $counts['roles']).' created' : null,
            $counts['grants'] ? $counts['grants'].' '.Str::plural('grant', $counts['grants']) : null,
            $counts['revokes'] ? $counts['revokes'].' '.Str::plural('revoke', $counts['revokes']) : null,
            $plan->restoresDrift && $counts['drift'] ? $counts['drift'].' drift restored' : null,
        ]);

        return 'Applied: '.implode(', ', $parts).'.';
    }

    private function warnAboutDrift(Plan $plan): void
    {
        $drift = $plan->counts()['drift'];

        if ($drift === 0 || $plan->restoresDrift) {
            return;
        }

        $this->warn(sprintf(
            "%d drifted %s left revoked. Grant %s again in the UI, remove %s from the manifest, or set 'drift' => 'restore'.",
            $drift,
            Str::plural('grant', $drift),
            $drift === 1 ? 'it' : 'them',
            $drift === 1 ? 'it' : 'them',
        ));
    }
}
