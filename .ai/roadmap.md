# Roadmap

The package is the first of four planned `amrcs92` portfolio packages. It comes from a real problem: a seeder that called `syncPermissions()` wiped grants admins had made in the UI. The repo stays private until `plan` and `apply` work, then goes public for Packagist.

Status key: ✅ done · 🔨 in progress · ⬜ not started

## v1.0 milestones

| # | Milestone | Status |
|---|---|---|
| 1 | Skeleton: config, state table migration, service provider, Pest + Testbench, CI matrix | ✅ |
| 2 | Manifest loading and validation, `Planner`, `permission-manifest:plan` command | ✅ |
| 3 | `permission-manifest:apply`: carries out a `Plan`, writes the state table, `--force` | ✅ |
| 4 | Locking (model-event guards, `LockedPermissionException`, `PermissionManifest::isLocked()` facade) and `permission-manifest:export` | ⬜ next |
| 5 | `permission-manifest:scan`: routes and Blade first | ⬜ |
| 6 | Docs polish, CHANGELOG, tag v1.0.0, make repo public, Packagist, blog post ("Stop `syncPermissions()` from wiping your admin's changes") | ⬜ |

After v1.0: install it in a real app to replace its permission seeders ("used in production").

## Milestone 4 plan (next)

Locking:
- `LockedPermissionException` (`src/Exceptions`).
- In the service provider's `boot`, listen to `updating` and `deleting` on the permission class from `PermissionRegistrar::getPermissionClass()`. Throw when `lock_manifest_permissions` is true and the permission's original name (and the manifest guard) is in the manifest. Changing other columns is allowed; only a rename is blocked.
- `PermissionManifest` service + facade with `isLocked(string $name): bool`, for a "System / Locked" badge in admin UIs.
- Tests: rename and delete throw, other permissions and other guards are unaffected, lock disabled allows both, `isLocked()`.

Export (`permission-manifest:export`):
- Writes `config/permission-manifest.php` from the database for the guard: every permission, every role with its grants. A role that has every permission becomes `'*'`? Decide, and record in `decisions.md`.
- Refuses to overwrite an existing file unless `--force`; `--path` for a different file.
- Generated file must load through `Manifest::fromConfig()` and give an empty plan (test: export, load, plan → no changes).
- Keep the published config's comments: render from a stub, not `var_export` alone.

Then: README (remove 🚧 from Locking and export), CHANGELOG.

## Milestone 3 (done)

- `Applier` (`src/Applying`): recomputes the plan inside one transaction, creates permissions and roles, grants, revokes, restores drift with `'restore'`, then rewrites the state: owned = wanted ∩ current, plus wanted ∩ previous state (keeps reported drift owned). Existing rows keep `applied_at`.
- `ApplyCommand`: prints the plan, asks (`--force` skips; non-interactive without `--force` exits 1), prints "Applied: …", warns about reported drift. With nothing to apply it doesn't ask but still records ownership.
- Printing shared through `Commands/Concerns/PrintsPlans` (trait, not a separate printer class).
- Spatie's `givePermissionTo` / `revokePermissionTo` already clear its permission cache, so the Applier doesn't.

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
