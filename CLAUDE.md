# CLAUDE.md

Laravel package `amrcs92/laravel-permission-manifest`: declare spatie/laravel-permission roles and permissions in config, then `plan` / `apply` them like Terraform, without wiping grants admins made in the UI.

**Before searching the code, read [.ai/index.md](.ai/index.md).** It lists the project notes (roadmap, architecture, decisions) and says which one to read for each task.

## Commands

```bash
composer test           # vendor/bin/pest (in-memory SQLite via Testbench)
composer format         # vendor/bin/pint (CI runs pint --test)
vendor/bin/pest tests/PlannerTest.php
```

## Conventions

- **TDD:** write the failing Pest test first, watch it fail, then implement.
- Supported: PHP 8.2+ (8.3+ on Laravel 13), Laravel 12 and 13, Spatie 6, 7 and 8. CI tests every combination with prefer-lowest and prefer-stable. Local vendor is Laravel 12 + Spatie 6.
- Keep logic out of commands: services return plain result objects (`Plan`), commands only print them or carry them out.
- Read Spatie models through `PermissionRegistrar::getPermissionClass()` / `getRoleClass()`, never `Spatie\Permission\Models\*` directly, so apps with custom models work.
- Everything is scoped to the manifest's guard.
- Work on a feature branch, not `main`.
- Commit messages: Conventional Commits (`feat:`, `fix:`, `chore:`, `ci:`, `docs:`), subject and body only. **Never add a `Co-Authored-By` trailer or any AI attribution.**
- When a milestone or step finishes, update the `.ai/` notes (see "Keeping these notes current" in `.ai/index.md`), the README (remove its 🚧) and `CHANGELOG.md` in the same branch.
