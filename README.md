# Laravel Permission Manifest

[![tests](https://github.com/amrcs92/laravel-permission-manifest/actions/workflows/tests.yml/badge.svg)](https://github.com/amrcs92/laravel-permission-manifest/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/amrcs92/laravel-permission-manifest.svg)](https://packagist.org/packages/amrcs92/laravel-permission-manifest)
[![Total Downloads](https://img.shields.io/packagist/dt/amrcs92/laravel-permission-manifest)](https://packagist.org/packages/amrcs92/laravel-permission-manifest/stats)
[![PHP Version](https://img.shields.io/packagist/dependency-v/amrcs92/laravel-permission-manifest/php)](https://packagist.org/packages/amrcs92/laravel-permission-manifest)
[![License](https://img.shields.io/github/license/amrcs92/laravel-permission-manifest)](LICENSE.md)

Define your [spatie/laravel-permission](https://github.com/spatie/laravel-permission) roles and permissions in code, and sync them to the database **without overwriting what admins changed in the UI**.

## The problem

Most apps seed permissions with something like this:

```php
$role->syncPermissions(['posts-view', 'posts-edit']);
```

It works on day one. After that, every run replaces the role's whole permission set, so anything an admin granted through your Roles screen disappears. Teams end up afraid to run the seeder on production, and new permissions get created by hand.

Two more problems come up over time:

- A route checks `permission:reports-export`, but nobody created that permission. The screen returns an unexplained 403.
- An admin renames or deletes a permission your code depends on, with the same result.

## The solution

This package works like `terraform plan` / `terraform apply` for permissions:

1. You declare permissions and default role grants in `config/permission-manifest.php`.
2. `plan` shows exactly what would change, and changes nothing.
3. `apply` makes those changes. It keeps track of which grants **it** made, so it only adds or removes those. Grants made in the UI are left alone.

## Installation

Requires PHP 8.3+, Laravel 12 or 13, and [spatie/laravel-permission](https://spatie.be/docs/laravel-permission) 6, 7 or 8, already set up (its migration run and the `HasRoles` trait on your user model).

```bash
composer require amrcs92/laravel-permission-manifest
php artisan vendor:publish --tag=permission-manifest-config
php artisan vendor:publish --tag=permission-manifest-migrations
php artisan migrate
```

## Quick start

**New app:** list your permissions and role grants in `config/permission-manifest.php` (see below), then:

```bash
php artisan permission-manifest:plan    # review what will change
php artisan permission-manifest:apply   # make the changes
```

**Existing app with roles already in the database:** generate the manifest from them first, so nothing changes on day one:

```bash
php artisan permission-manifest:export --force   # --force: the published config already exists
php artisan permission-manifest:plan             # shows no changes
php artisan permission-manifest:apply --force    # records which grants the manifest now owns
```

From then on, edit the manifest instead of writing seeders, and run `apply` on every deploy.

## Defining the manifest

```php
// config/permission-manifest.php
return [
    'guard' => 'web',

    'permissions' => [
        'posts-view',
        'posts-edit',
        'posts-delete',
    ],

    'roles' => [
        'admin'  => '*',                        // always gets every permission
        'editor' => ['posts-view', 'posts-edit'],
    ],

    'lock_manifest_permissions' => true,
    'drift' => 'report',                        // or 'restore'
];
```

Every role grant must name a permission from `permissions`, so a typo fails with a clear error instead of creating a new permission. Roles in your database that aren't in the manifest are never touched.

## Commands

### `permission-manifest:plan`

Shows the changes `apply` would make, and changes nothing.

```
Permissions
  + posts-delete

Roles
  editor
    ~ grant  posts-delete
    - revoke posts-archive          (removed from manifest)
    ! drift  posts-edit             (manifest grant revoked in the UI)
    = keep   reports-view           (granted in the UI, not managed)

Plan: 1 permission to create, 1 grant, 1 revoke, 1 drift.
```

Roles that `apply` will create are shown as `+ editor (new role)`.

| Exit code | Meaning |
|---|---|
| `0` | No changes. UI grants (`= keep`) don't count as changes. |
| `1` | The manifest is invalid, for example a role grants a permission that isn't in `permissions`. |
| `2` | There are changes, including drift, so CI can fail a build when the database and the manifest disagree. |

### `permission-manifest:apply`

Shows the plan, asks for confirmation, then applies it in one database transaction: if any step fails, nothing changes.

```
Plan: 1 permission to create, 1 grant, 1 revoke.

 Apply these changes? (yes/no) [no]:
 > yes

Applied: 1 permission created, 1 grant, 1 revoke.
```

Use `--force` in deploy scripts. Without `--force` and without a terminal to ask in, `apply` changes nothing and exits with `1`, so a forgotten flag fails loudly instead of silently skipping.

Safe to run on every deploy: when there is nothing to change it doesn't ask, and only records which existing grants the manifest owns.

With `'drift' => 'report'`, drifted grants stay revoked and `apply` tells you how to resolve them. Removing a permission from the manifest revokes the grants `apply` made, but doesn't delete the permission.

### `permission-manifest:scan`

Finds permission names your app checks that the manifest doesn't define (a typo or a forgotten permission means an unexplained 403), and manifest permissions nothing seems to use.

It reads:

- **route middleware:** `permission:`, `role_or_permission:` (names that aren't roles), `PermissionMiddleware::using()`, and `can:` without a model. Aliases and middleware groups are resolved the way your app defines them.
- **Blade:** `@can`, `@cannot`, `@canany`, `@elsecan` and `@elsecannot` with string names.

```
Used but not in the manifest
  reports-export
    GET /reports/export (reports.export)
    resources/views/reports/index.blade.php:12

In the manifest but not found in routes or Blade
  posts-archive

Scan: 1 used but not in the manifest, 1 not found.
```

| Exit code | Meaning |
|---|---|
| `0` | Every name used is in the manifest. Unused manifest permissions don't fail the scan. |
| `1` | The manifest is invalid. |
| `2` | Something is used but not in the manifest. |

Not counted: policy checks that pass a model (`@can('update', $post)`, `can:update,post`), abilities defined with `Gate::define()`, and names listed in `scan.ignore`. Checks whose name isn't a string (`@can($permission)`) are listed as skipped. PHP calls (`Gate::allows()`, `$user->can()`, `$this->authorize()`) are not scanned yet ([planned](#planned)), so "not found" means not found in routes or Blade.

### `permission-manifest:export`

Writes `config/permission-manifest.php` from your database, so an existing app can start using the package in one step. It exports every permission and role of the configured guard, exactly as they are, so `plan` shows no changes afterwards. It keeps the config file's comments and your current guard, locking, drift and table settings.

```
Wrote 14 permissions and 3 roles to config/permission-manifest.php.
Role [admin] has every permission. Change it to '*' if it should also get permissions added later.
Check it with: php artisan permission-manifest:plan
```

It refuses to overwrite an existing file unless you pass `--force`. Use `--path` to write somewhere else.

After the next `apply`, the manifest owns every exported grant: removing one from the manifest then revokes it.

## In CI and deploys

Run `apply` after migrations on every deploy:

```bash
php artisan migrate --force
php artisan permission-manifest:apply --force
```

Run `scan` in CI to catch permission typos before they reach production. It doesn't need a database:

```yaml
# .github/workflows/tests.yml
- name: Check permissions used in routes and views
  run: php artisan permission-manifest:scan
```

To check a server against the manifest without changing it, for example before a deploy, run `plan`: it exits with `2` when they disagree.

## How the three-way sync works

`apply` compares three things: the **manifest**, the **current database**, and the **last-applied state** (stored in the `permission_manifest_state` table).

| Situation | What `apply` does |
|---|---|
| Grant added to the manifest | Grants it |
| Grant removed from the manifest since the last apply | Revokes it |
| Grant made in the UI, never in the manifest | Leaves it alone |
| Manifest grant that an admin revoked in the UI | Reports drift (`'drift' => 'report'`) or grants it again (`'drift' => 'restore'`) |
| Role with `'*'` | Gets every permission, always |

## Locking

With `lock_manifest_permissions` enabled, renaming, deleting or moving a manifest permission to another guard throws a `LockedPermissionException`, whether it happens in the UI, tinker or another seeder. To rename one, change the manifest instead.

Locking uses Eloquent model events, so it covers `$permission->update()`, `->save()` and `->delete()`. Query-builder writes such as `Permission::where(...)->delete()` skip model events and are not blocked.

To show a "System / Locked" badge in your own admin UI:

```php
use Amrcs92\PermissionManifest\Facades\PermissionManifest;

PermissionManifest::isLocked($permission->name); // bool, false when locking is disabled
```

## FAQ

**Why not `syncPermissions()` in a seeder?**
It replaces a role's whole permission set on every run, so grants made in your admin UI disappear. `apply` only adds and removes the grants it made itself.

**What happens when I remove a permission from the manifest?**
`apply` revokes the grants it made for it. The permission itself stays in the database, so grants an admin made in the UI keep working. If you no longer need it, delete it yourself. With locking on, remove it from the manifest first.

**Does it work with custom permission and role models?**
Yes. It uses the models configured in `config/permission.php`.

**Multiple guards or Spatie teams?**
Not yet: one guard per manifest, and teams aren't supported. Both are [planned](#planned).

## Planned

- Scan PHP permission checks (`Gate::allows()`, `$user->can()`, `$this->authorize()`)
- Multiple guards in one manifest
- Spatie teams support

Want one of these sooner? [Open an issue](https://github.com/amrcs92/laravel-permission-manifest/issues).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Testing

```bash
composer test
```

## License

MIT. See [LICENSE.md](LICENSE.md).

## Support

If this package saves you time, you can [buy me a coffee on Ko-fi](https://ko-fi.com/amrashraf92). Starring the repo helps too.
