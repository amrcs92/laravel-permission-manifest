<?php

namespace Amrcs92\PermissionManifest\Commands;

use Amrcs92\PermissionManifest\Commands\Concerns\PrintsPlans;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Console\Command;

class PlanCommand extends Command
{
    use PrintsPlans;

    /** Exit code when the database and the manifest disagree, so CI can fail the build. */
    public const int CHANGES = 2;

    protected $signature = 'permission-manifest:plan';

    protected $description = 'Show the changes apply would make to roles and permissions, without changing anything';

    public function handle(Planner $planner): int
    {
        if (! $manifest = $this->loadManifest()) {
            return self::FAILURE;
        }

        $plan = $planner->plan($manifest);

        $this->printPlan($plan);

        if (! $plan->hasChanges()) {
            $this->info('No changes. The database matches the manifest.');

            return self::SUCCESS;
        }

        $this->line($this->planSummary($plan));

        return self::CHANGES;
    }
}
