# Changelog

All notable changes to `laravel-permission-manifest` are documented in this file.

## Unreleased

- Package skeleton: config, state table migration, service provider, test setup and CI.
- Manifest validation: a role that grants a permission missing from `permissions` is rejected.
- `permission-manifest:plan` command: shows permissions and roles to create, and per-role grants, revokes, drift and UI grants. Exits `0` in sync, `1` on an invalid manifest, `2` with changes.
- `permission-manifest:apply` command: applies the plan in one transaction after confirmation (`--force` to skip it), and records which grants the manifest owns, so later runs never revoke grants made in the UI.
- Locking: with `lock_manifest_permissions` on, renaming, deleting or moving a manifest permission to another guard throws `LockedPermissionException`. `PermissionManifest::isLocked()` for admin UIs.
- `permission-manifest:export` command: writes the manifest from the database, keeping the config comments and current settings.
- Requires spatie/laravel-permission `^6.12|^7.0|^8.0`.
