# 11 Migration and Compatibility

Legacy estate: about 100 `change_*` functions across 12 modules. Audit before reuse.

## What the package contains now
- `blank-desk-compat`: two shims, `change_newspaper_url()` to `bd_story_url()` and `change_front_plan()` to a read of `bd_placements`, plus a `[bd_story]` shortcode.
- No importer. There is no dry-run, apply, verify or rollback tool, and no old-id to new-id map in code. The steps below are the required procedure for the work, not a built feature.

## Procedure when the migration is built
- Dry run, then apply, then verify, then rollback or export.
- Map old ids to new ids. A rerun must not duplicate.
- Keep old URLs or make validated redirects.
- Never import `blank.sql.gz` into live.
- Quarantine unknown desk or language.
- Never run old and new route, billing or sitemap owners at the same time.
- Payment provider ids: no provider is wired, so there are no test ids to move yet.

See `docs/legacy-compatibility.md` for the per-module status.
