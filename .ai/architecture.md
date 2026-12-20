# Architecture

## File map

```
config/permission-manifest.php            guard, permissions, roles, lock flag, drift strategy, scan settings,
                                          state table name. Also the template ManifestExporter fills in
database/migrations/
  create_permission_manifest_state_table.php.stub
                                          permission_manifest_state: role_name, permission_name,
                                          guard_name, applied_at (unique on the three names)
src/
  PermissionManifestServiceProvider.php   merges config; registers lock listeners (always) and commands,
                                          config + migration publishing (console only)
  Manifest.php                            validated config value object (fromConfig, restoresDrift)
  PermissionManifest.php                  isLocked(), guardUpdate(), guardDelete(): the locking rules
  Facades/PermissionManifest.php          facade for isLocked()
  Exceptions/
    InvalidManifestException.php
    LockedPermissionException.php         renaming() / deleting() named constructors
  Commands/
    PlanCommand.php                       permission-manifest:plan. Prints a Plan; exits 0 / 1 / 2
    ApplyCommand.php                      permission-manifest:apply [--force]. Prints, confirms, runs the Applier
    ExportCommand.php                     permission-manifest:export [--path] [--force]
    ScanCommand.php                       permission-manifest:scan. Prints a ScanResult; exits 0 / 1 / 2
    Concerns/PrintsPlans.php              loadManifest(), printPlan(), planSummary(), shared by both commands
  Applying/
    Applier.php                           one transaction: re-plans, creates, grants, revokes, restores drift,
                                          then rewrites the state table. Returns the Plan it applied
  Exporting/
    ManifestExporter.php                  read() DB for the guard; render() fills config/permission-manifest.php
                                          (the package's own file is the template, comments kept)
  Scanning/
    Scanner.php                           routes + Blade vs manifest -> ScanResult (undefined, unused, skipped)
    RouteScanner.php                      middleware per route -> list<Usage>
    BladeScanner.php                      @can-family directives -> BladeScanResult (usages, skipped)
    Usage.php, ScanResult.php, BladeScanResult.php
  Planning/
    Planner.php                           reads DB + state, builds a Plan. Never writes.
    Plan.php                              permissionsToCreate, rolesToCreate, roles[name => RolePlan],
                                          restoresDrift, counts(), hasChanges(), hasChangesToApply(), role(name)
    RolePlan.php                          grant, revoke, drift, keep (each sorted by name)
tests/
  TestCase.php                            Testbench; runs Spatie's migration stub + ours on SQLite
  Pest.php                                shared helpers: manifest(), roleWith(), lastApplied()
  ManifestTest, PlannerTest, PlanCommandTest, ApplierTest, ApplyCommandTest,
  LockingTest, ExportCommandTest, RouteScannerTest, BladeScannerTest,
  ScanCommandTest, ServiceProviderTest
.ai/                                      notes for AI assistants and contributors (not shipped)
```

All v1.0 features are built; milestone 6 is release work.

## Flow

```
config ──Manifest::fromConfig──▶ Manifest ──Planner::plan──▶ Plan ──▶ PlanCommand prints it
                                                               └──▶ ApplyCommand / Applier carries it out
```

## The three-way sync

For each role, with the manifest guard only:

- **M** (wanted): the role's manifest grants. For a `'*'` role, every manifest permission plus every permission already in the DB.
- **D** (current): the role's permissions in the DB.
- **S** (applied): the role's rows in the state table. Treated as empty when the role no longer exists in the DB.

```
grant  = (M − D) − drift
drift  = (M − D) ∩ S        (always empty for '*' roles: they get everything back)
revoke = (S − M) ∩ D
keep   = D − M − S          (UI grants; shown, never touched, not a change)
```

After changing grants, the Applier rewrites the state for each existing manifest role (D is now the updated grants):

```
owned = (M ∩ D) ∪ (M ∩ S)   # M ∩ S − D is reported drift: stays owned so it stays reported
```

Everything else in the guard's state is deleted (grants removed from the manifest, roles removed from the manifest). This also covers M ∩ D − S (taking ownership of an existing grant) and S − M − D (removed and already revoked).

`hasChangesToApply()` is `hasChanges()` without reported drift: drift only counts when `'restore'` will grant it again.

Roles considered = manifest roles ∪ roles in the state. A state-only role that was deleted in the DB is skipped. A manifest role missing from the DB goes in `rolesToCreate` and gets all of M as grants.

`hasChanges()` counts created permissions, created roles, grants, revokes and drift. `keep` is not a change.
