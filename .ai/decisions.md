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
