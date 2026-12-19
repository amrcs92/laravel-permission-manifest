# Roadmap

The package is the first of four planned `amrcs92` portfolio packages. It comes from a real problem: a seeder that called `syncPermissions()` wiped grants admins had made in the UI. The repo stays private until `plan` and `apply` work, then goes public for Packagist.

Status key: ✅ done · 🔨 in progress · ⬜ not started

## v1.0 milestones

| # | Milestone | Status |
|---|---|---|
| 1 | Skeleton: config, state table migration, service provider, Pest + Testbench, CI matrix | ✅ |
| 2 | Manifest loading and validation, `Planner`, `permission-manifest:plan` command | ✅ |
| 3 | `permission-manifest:apply`: carries out a `Plan`, writes the state table, `--force` | ⬜ next |
| 4 | Locking (model-event guards, `LockedPermissionException`, `PermissionManifest::isLocked()` facade) and `permission-manifest:export` | ⬜ |
| 5 | `permission-manifest:scan`: routes and Blade first | ⬜ |
| 6 | Docs polish, CHANGELOG, tag v1.0.0, make repo public, Packagist, blog post ("Stop `syncPermissions()` from wiping your admin's changes") | ⬜ |

After v1.0: install it in a real app to replace its permission seeders ("used in production").

## Milestone 3 plan (next)

- `Applier` service: takes a `Manifest` + fresh `Plan`, runs in one DB transaction:
  create permissions and roles, grant, revoke, restore drift when `restoresDrift`.
- Rewrite the role's state rows to `M ∩ D` after applying (see `.ai/architecture.md`: this also adopts existing grants and drops stale rows). With `'drift' => 'report'`, keep drifted grants in the state so they stay reported.
- Reset Spatie's permission cache after writing (`PermissionRegistrar::forgetCachedPermissions()`).
- `ApplyCommand`: prints the plan (reuse `PlanCommand`'s rendering, extract it to a `PlanPrinter`), asks for confirmation, `--force` skips it; exits `0` on success or no changes.
- Tests: each sync-table row end to end (apply, then plan again shows no changes), UI grants survive, drift report vs restore, wildcard roles, idempotent second run.
- README: remove 🚧 from `apply`, CHANGELOG, then consider making the repo public.

## Milestone 2 (done)

- `Manifest::fromConfig()` with validation (`InvalidManifestException`)
- `Planner` returning `Plan` / `RolePlan`, one test per README sync-table row
- `permission-manifest:plan`: README output format, exit codes 0 / 1 / 2
- Spatie constraint tightened to `^6.12|^7.0|^8.0` (6.12 is the oldest that installs with Laravel 12)

## Later releases

- v1.1: scan PHP `can()` / `authorize()` / `Gate::allows()` calls
- v1.2: multiple guards
- v1.3: Spatie teams support

## Open questions

- Should `plan` have a `--json` option for CI tools? (Cheap to add, since `Plan` is plain data.)
