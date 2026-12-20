# CLAUDE.md

Laravel package `amrcs92/laravel-permission-manifest`: declare spatie/laravel-permission roles and permissions in config, then `plan` / `apply` them like Terraform, without wiping grants admins made in the UI.

**Read these before searching the code:**

- [.ai/roadmap.md](.ai/roadmap.md): milestones, what is done, the next step. Start here when resuming work.
- [.ai/architecture.md](.ai/architecture.md): file map, how the three-way sync works, the exact set rules.
- [.ai/decisions.md](.ai/decisions.md): design decisions and why, so they are not re-argued.
- `.ai/private/` (git-ignored, local only, may be missing): private notes. Read them if present; never commit this folder.
- [README.md](README.md): the public v1 spec. Features marked 🚧 are not built yet.

## Commands

```bash
composer test           # vendor/bin/pest (in-memory SQLite via Testbench)
composer format         # vendor/bin/pint (CI runs pint --test)
vendor/bin/pest tests/PlannerTest.php
```

## Conventions

- **TDD:** write the failing Pest test first, watch it fail, then implement.
- Supported: PHP 8.3+, Laravel 12 and 13, Spatie 6, 7 and 8. CI tests every combination with prefer-lowest and prefer-stable. Local vendor is Laravel 12 + Spatie 6.
- Keep logic out of commands: services return plain result objects (`Plan`), commands only print them or carry them out.
- Read Spatie models through `PermissionRegistrar::getPermissionClass()` / `getRoleClass()`, never `Spatie\Permission\Models\*` directly, so apps with custom models work.
- Everything is scoped to the manifest's guard.
- Work on a feature branch, not `main`.
- Commit messages: Conventional Commits (`feat:`, `fix:`, `chore:`, `ci:`, `docs:`), subject and body only. **Never add a `Co-Authored-By` trailer or any AI attribution.**
- When a milestone or step finishes, update `.ai/roadmap.md`, the README (remove its 🚧) and `CHANGELOG.md` in the same branch. Update the file map in `.ai/architecture.md` when files are added or moved, and add new design decisions to `.ai/decisions.md`.
