# Decisions

Newest last. Each entry: the decision, then why.

1. **Separate package, not part of a toolkit.** One package per problem; it reaches the large Spatie audience on its own.
2. **Laravel 12 and 13, Spatie 6 to 8. Laravel 11 dropped.** Every Laravel 11 release has open security advisories and Composer refuses to install it. Supporting only Spatie 6 would look outdated at launch.
3. **A state table records which grants the manifest made.** Without it, a sync can't tell a manifest grant from a UI grant. This is what makes "don't wipe the admin's changes" possible.
4. **A role grant must name a permission in `permissions`.** A typo throws `InvalidManifestException` instead of silently creating a new permission. The whole point of the package is to catch missing or misspelled permissions.
5. **`'*'` roles ignore drift.** They always get every permission, including ones created in the UI, so a revocation in the UI is granted again on apply.
6. **Drift counts as a change** (plan exits `2`), even with `'drift' => 'report'`. The database and the manifest disagree, and CI should see that. Fix it in the UI or remove the grant from the manifest.
7. **A role deleted in the UI but still in the manifest is recreated with all its grants**, not reported as drift for each one. Its old state rows describe a role that no longer exists.
8. **Removing a permission from the manifest does not delete the permission.** `apply` only revokes the grants it made. Deleting permissions could break UI grants and is out of scope for v1.
9. **The Planner only reads.** It returns a plain `Plan`; commands print it or carry it out. This keeps the logic testable without console output.
10. **`apply` always records ownership, even with nothing to change, and without asking.** It only writes the state table then. Without it, an app that adopts the package with grants already in place would never have them owned, so removing one from the manifest later would not revoke it.
11. **Without `--force`, a non-interactive `apply` changes nothing and exits `1`.** A deploy script that forgot `--force` should fail loudly, not pass while skipping the sync.
12. **The Applier re-plans inside its transaction** instead of taking the plan the command printed. It applies what is true at that moment; the gap between printing and confirming is not trusted.
13. **Export writes roles exactly as they are, never `'*'`.** `'*'` changes behavior: the role would automatically get every permission created later. An exported manifest must plan no changes, so export prints a tip for roles that have every permission and leaves the choice to the developer.
14. **Export uses the package's own config file as its template** instead of a separate stub, so the comments exist in one place. It keeps the app's current guard, locking, drift and table settings, because `--force` usually overwrites the published config.
15. **Locking uses Eloquent model events.** That covers the UI, tinker and seeders without wrapping Spatie's models. Query-builder writes skip events; this is documented rather than worked around.
16. **`isLocked()` returns false when locking is disabled**, even for manifest permissions. A "Locked" badge should mean the permission can't actually be changed.
17. **`scan` constructs the app's HTTP kernel before reading routes.** Middleware aliases and groups from `bootstrap/app.php` reach the router only when that kernel is constructed, which artisan never does. Without this, every `permission:` and `can:` route would be missed in a real app while tests (which register aliases by hand) still passed.
18. **A check that passes a model is a policy check, not a permission**: `can:update,post`, `@can('update', $post)`, `@canany([...], $post)`. They are ignored, not reported.
19. **Unused manifest permissions don't fail `scan`.** PHP calls aren't scanned until v1.1, so "not found" can be wrong; only "used but not in the manifest" (a certain 403 or an unmanaged permission) exits 2.
20. **Abilities from `Gate::define()` are ignored automatically**, plus a `scan.ignore` list for anything else that isn't a permission.
21. **PHP 8.3 is the minimum** (decided with the user, 2026-12-20). Raised before v1.0, so it breaks nobody; PHP 8.2 security support ends 2026-12-31 and Laravel 13 already needs 8.3. Class constants are typed (`const int`, `const string`).
22. **`scan` must work without a database**, because CI often has none. The only database read (role names for `role_or_permission:`) falls back to the manifest's roles on a query or connection error.
