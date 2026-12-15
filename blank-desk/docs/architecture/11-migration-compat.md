# 11 Migration and compatibility

`blank-desk-compat` is the only compatibility owner. It is self-contained and uses the current services through `function_exists()`.

## Helpers and shortcodes

- 99 legacy `change_*` helpers are defined. `change_newspaper_url()` is preserved and delegates to `bd_story_url()`. `change_front_plan()` reads `bd_placements`.
- 30 legacy shortcodes are registered. Current tags `bd_story`, `bd_wall` and `bd_newsletter_signup` are preserved when their module is active.
- Retired helpers and shortcodes still exist for old theme code, but return an empty value and write nothing.
- The complete preserved/replaced/retired table is in `docs/legacy-compatibility.md`.

## Migration path

| Step | Function | Writes |
|---|---|---|
| Dry run | `bd_compat_migration_plan($rows)` | No |
| Apply | `bd_compat_migration_apply($rows, $uid)` | Creates `bd_story` drafts with `bd_legacy_id` / `bd_compat_run`; writes optional redirected old path |
| Verify | `bd_compat_migration_verify($rows)` | No |
| Rollback | `bd_compat_migration_rollback($runId, $uid)` | Deletes only that run's stories and redirects; marks the run rolled back |

Apply is idempotent: an old id that already has a story is skipped. Each run stores its created ids, redirects, errors and status in `bd_compat_runs` (last 20 runs). Unknown desk or language rows are refused in the dry run. Old and new routing, billing and sitemap owners must never run at the same time.

Tests: `plugins/blank-desk-compat/tests/live-compat.php`.
