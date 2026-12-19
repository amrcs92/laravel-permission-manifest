# Architecture

## File map

```
config/permission-manifest.php            guard, permissions, roles, lock flag, drift strategy, state table name
database/migrations/
  create_permission_manifest_state_table.php.stub
                                          permission_manifest_state: role_name, permission_name,
                                          guard_name, applied_at (unique on the three names)
src/
  PermissionManifestServiceProvider.php   merges config; publishes config + migration
  Manifest.php                            validated config value object (fromConfig, restoresDrift)
  Exceptions/InvalidManifestException.php
  Commands/PlanCommand.php                permission-manifest:plan. Renders a Plan; exits 0 / 1 / 2
  Planning/
    Planner.php                           reads DB + state, builds a Plan. Never writes.
    Plan.php                              permissionsToCreate, rolesToCreate, roles[name => RolePlan],
                                          restoresDrift, counts(), hasChanges(), role(name)
    RolePlan.php                          grant, revoke, drift, keep (each sorted by name)
tests/
  TestCase.php                            Testbench; runs Spatie's migration stub + ours on SQLite
  ManifestTest.php, PlannerTest.php, PlanCommandTest.php, ServiceProviderTest.php
.ai/                                      notes for AI assistants and contributors (not shipped); start at index.md
```

Planned (not built yet): `ApplyCommand`, `ExportCommand`, `ScanCommand`, an `Applier` service, locking guards, a `PermissionManifest` facade.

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

Not shown, but `apply` must handle them in the state table:

- M ∩ D − S: the manifest takes ownership of an existing grant. Add it to the state.
- S − M − D: removed from the manifest and already revoked. Remove it from the state.

Roles considered = manifest roles ∪ roles in the state. A state-only role that was deleted in the DB is skipped. A manifest role missing from the DB goes in `rolesToCreate` and gets all of M as grants.

`hasChanges()` counts created permissions, created roles, grants, revokes and drift. `keep` is not a change.
