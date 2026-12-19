# Roadmap

The package is the first of four planned `amrcs92` portfolio packages. It comes from a real problem: a seeder that called `syncPermissions()` wiped grants admins had made in the UI. The repo stays private until `plan` and `apply` work, then goes public for Packagist.

Status key: ✅ done · 🔨 in progress · ⬜ not started

## v1.0 milestones

| # | Milestone | Status |
|---|---|---|
| 1 | Skeleton: config, state table migration, service provider, Pest + Testbench, CI matrix | ✅ |
| 2 | Manifest loading and validation, `Planner`, `permission-manifest:plan` command | 🔨 |
| 3 | `permission-manifest:apply`: carries out a `Plan`, writes the state table, `--force` | ⬜ |
| 4 | Locking (model-event guards, `LockedPermissionException`, `PermissionManifest::isLocked()` facade) and `permission-manifest:export` | ⬜ |
| 5 | `permission-manifest:scan`: routes and Blade first | ⬜ |
| 6 | Docs polish, CHANGELOG, tag v1.0.0, make repo public, Packagist, blog post ("Stop `syncPermissions()` from wiping your admin's changes") | ⬜ |

After v1.0: install it in a real app to replace its permission seeders ("used in production").

## Milestone 2 detail

- ✅ `Manifest::fromConfig()` with validation (`InvalidManifestException`)
- ✅ `Planner` returning `Plan` / `RolePlan`, one test per README sync-table row
- ⬜ `PlanCommand` (`permission-manifest:plan`): prints the plan in the README format, exits `2` when there are changes, `0` when in sync, `1` on an invalid manifest
- ⬜ Register the command in the service provider; tests for output and exit codes
- ⬜ README: remove 🚧 from `plan`, update CHANGELOG
- ⬜ Tighten `composer.json` to `spatie/laravel-permission: ^6.12|^7.0|^8.0` (6.12 is the oldest that installs with Laravel 12)

## Later releases

- v1.1: scan PHP `can()` / `authorize()` / `Gate::allows()` calls
- v1.2: multiple guards
- v1.3: Spatie teams support

## Open questions

- Should `plan` have a `--json` option for CI tools? (Cheap to add, since `Plan` is plain data.)
