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
| 5 | `permission-manifest:scan`: routes and Blade first | ✅ |
| 6 | Raise minimum PHP to 8.3, docs polish, CHANGELOG, tag v1.0.0, make repo public, Packagist, blog post ("Stop `syncPermissions()` from wiping your admin's changes") | ✅ v1.0.0 public on GitHub and Packagist (2026-12-20) |

After v1.0: install it in a real app to replace its permission seeders ("used in production").

## Milestone 6, first step: require PHP 8.3+

Decided with the user on 2026-12-20: do it after `scan`, before the v1.0 tag. Nothing is released yet, so it breaks nobody; after v1.0 it would need a v2.0. PHP 8.2 security support ends 2026-12-31, and Laravel 13 already needs 8.3.

- `composer.json`: `"php": "^8.3"`; run `composer update` locally (Laragon PHP 8.3).
- `.github/workflows/tests.yml`: remove `'8.2'` from the PHP matrix and the "Laravel 13 requires PHP 8.3+" exclude.
- README "Requires" line: PHP 8.3+. CLAUDE.md "Supported" line. CHANGELOG.
- Optional: use 8.3 features where they help (typed class constants, `#[\Override]`), e.g. with Rector's PHP 8.3 set. No behavior changes.
- Add a `decisions.md` entry.

## Milestone 6 progress

- ✅ PHP 8.3 minimum (typed class constants too).
- ✅ Tried in a fresh Laravel 13 + Spatie 8.6 app (scratchpad, path repository): install, export, plan, apply, a manifest edit plus UI changes, locking, scan. Found and fixed: export printed absolute paths; scan crashed without a database (role_or_permission read roles from the DB).
- ✅ README: quick start, "In CI and deploys", FAQ, Spatie setup prerequisite, roadmap v1.0 ticked.
- ✅ CHANGELOG `1.0.0 - 2026-12-20`, merged, tagged `v1.0.0`, GitHub release created, repo description and topics set (repo still private).
- ✅ Repo public, on Packagist (https://packagist.org/packages/amrcs92/laravel-permission-manifest), auto-update hook active, Ko-fi funding shown. Verified a clean `composer require` of v1.0.0 from Packagist in a fresh Laravel 13 app.
- ⬜ User: enable Sponsorships in repo Settings → General → Features (FUNDING.yml is in place).
- ⬜ Blog post draft.

Note for testing in a real app from Claude Code: new Laravel 13 apps include `laravel/pao`, which detects AI agents and collapses whitespace and colors in artisan output. Run with `PAO_DISABLE=1` to see what a human sees.

## Milestone 6, the original plan

After the PHP 8.3 step above:
- **Try it in a real app first**, from a local path repository (`composer.json` `repositories: [{type: path, url: ../laravel-permission-manifest}]`): export, plan, apply, scan. Fix whatever that turns up before tagging.
- **README polish:** a short "Quick start", a CI example (`plan` exiting 2 in GitHub Actions, `apply --force` in a deploy script), the badges working once public, an FAQ ("why not syncPermissions()?").
- **CHANGELOG:** turn "Unreleased" into `1.0.0 - <date>`.
- **Repo:** make it public (the user does this; Claude can't change visibility), add topics, description, and a GitHub release for v1.0.0.
- **Packagist:** submit the repo URL, enable the GitHub webhook for auto-updates (the user does this with their Packagist account).
- **Tag** `v1.0.0` after CI is green on main.
- **Blog post** draft: "Stop `syncPermissions()` from wiping your admin's changes".

## Milestone 5 (done)

- `RouteScanner`: constructs the HTTP kernel first (that copies the app's middleware aliases and groups to the router, which artisan never does on its own), then reads `Router::gatherRouteMiddleware()` per route. Matches Spatie `PermissionMiddleware` and `RoleOrPermissionMiddleware` (minus role names from the DB and the manifest) and `Authorize` (`can:`) with exactly one argument. Subclasses count. Location: `GET /uri (route.name)`.
- `BladeScanner`: regex for the directives (not after a word character or `@`), then a small quote- and bracket-aware parser for the arguments. A second argument means a policy check: ignored. A non-literal name: skipped, reported with `file:line`.
- `Scanner` combines both and compares with the manifest; `Gate::abilities()` and `scan.ignore` are excluded. `ScanCommand` exits 2 only for names used but not in the manifest.
- Config gained `scan.views` (null = `resource_path('views')`) and `scan.ignore`; export keeps them.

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
