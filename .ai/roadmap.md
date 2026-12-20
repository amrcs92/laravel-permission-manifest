# Roadmap

The package is the first of four planned `amrcs92` portfolio packages. It comes from a real problem: a seeder that called `syncPermissions()` wiped grants admins had made in the UI. The repo stays private until `plan` and `apply` work, then goes public for Packagist.

Status key: ✅ done · 🔨 in progress · ⬜ not started

## v1.0 milestones

| # | Milestone | Status |
|---|---|---|
| 1 | Skeleton: config, state table migration, service provider, Pest + Testbench, CI matrix | ✅ |
| 2 | Manifest loading and validation, `Planner`, `permission-manifest:plan` command | ✅ |
| 3 | `permission-manifest:apply`: carries out a `Plan`, writes the state table, `--force` | ✅ |
| 4 | Locking (model-event guards, `LockedPermissionException`, `PermissionManifest::isLocked()` facade) and `permission-manifest:export` | ✅ |
| 5 | `permission-manifest:scan`: routes and Blade first | ⬜ next |
| 6 | Raise minimum PHP to 8.3, docs polish, CHANGELOG, tag v1.0.0, make repo public, Packagist, blog post ("Stop `syncPermissions()` from wiping your admin's changes") | ⬜ |

After v1.0: install it in a real app to replace its permission seeders ("used in production").

## Milestone 6, first step: require PHP 8.3+

Decided with the user on 2026-12-20: do it after `scan`, before the v1.0 tag. Nothing is released yet, so it breaks nobody; after v1.0 it would need a v2.0. PHP 8.2 security support ends 2026-12-31, and Laravel 13 already needs 8.3.

- `composer.json`: `"php": "^8.3"`; run `composer update` locally (Laragon PHP 8.3).
- `.github/workflows/tests.yml`: remove `'8.2'` from the PHP matrix and the "Laravel 13 requires PHP 8.3+" exclude.
- README "Requires" line: PHP 8.3+. CLAUDE.md "Supported" line. CHANGELOG.
- Optional: use 8.3 features where they help (typed class constants, `#[\Override]`), e.g. with Rector's PHP 8.3 set. No behavior changes.
- Add a `decisions.md` entry.

## Milestone 5 plan (next): `permission-manifest:scan`

Goal: find permission names the app uses that the manifest doesn't define (a guaranteed 403), and manifest permissions nothing uses.

- **Routes:** walk `Route::getRoutes()` and each route's `gatherMiddleware()`. Resolve aliases through `Router::getMiddleware()`, so `permission:` and any alias that points to Spatie's `PermissionMiddleware` both count, plus `PermissionMiddleware::using()` strings (`Spatie\Permission\Middleware\PermissionMiddleware:a|b`). Split names on `|`; ignore the optional guard argument. `role_or_permission:` names are permissions only if they aren't role names. `can:ability` counts; `can:ability,model` is a policy check and is skipped.
- **Blade:** regex over `resources/views/**/*.blade.php` for `@can`, `@cannot`, `@canany`, `@elsecan`, `@elsecannot` with string literals. Count dynamic arguments as "skipped" instead of guessing. Report `file:line`.
- **Config:** `scan.views` paths and a `scan.ignore` list (for Gate abilities that aren't permissions).
- **Output:** "Used but not defined" (name, where) and "Defined but not found in routes or Blade" (worded carefully: PHP calls aren't scanned until v1.1). Exit `2` when something is used but not defined, so CI can fail; unused permissions don't fail it.
- README: the scan section lists PHP calls (`Gate::allows`, `can()`, `authorize()`), but those are v1.1. Mark them as such when scan ships.
- Tests: Testbench routes defined in the test, Blade fixtures in `tests/fixtures/views`.

## Milestone 4 (done)

- Locking: `PermissionManifest` service (`src/PermissionManifest.php`) + facade. The provider's `boot` (not only in console) registers `updating` / `deleting` listeners on the configured permission class. A rename or guard change of a locked permission, or its delete, throws `LockedPermissionException`. Config is read on every call. Query-builder writes are not covered (documented).
- Export: `ManifestExporter` (`src/Exporting`) reads the guard's permissions and roles, and renders the package's own config file as the template (regex-replaces the six settings; throws if the template stops matching). `ExportCommand`: `--path`, `--force`, a `'*'` tip for roles with every permission.
- Tests define an `api` auth guard: Spatie needs a user model for a permission's guard when it's deleted.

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
