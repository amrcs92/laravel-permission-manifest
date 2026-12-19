# Changelog

All notable changes to `laravel-permission-manifest` are documented in this file.

## Unreleased

- Package skeleton: config, state table migration, service provider, test setup and CI.
- Manifest validation: a role that grants a permission missing from `permissions` is rejected.
- `permission-manifest:plan` command: shows permissions and roles to create, and per-role grants, revokes, drift and UI grants. Exits `0` in sync, `1` on an invalid manifest, `2` with changes.
- Requires spatie/laravel-permission `^6.12|^7.0|^8.0`.
