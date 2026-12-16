---
name: blank-desk-layout-frontpage
description: Organize the global front page, page grids, newspaper layout, blocks and presentations with versioned changes and no filler.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, layout, front-page, grid]
    policy: hermes/policy/editorial-policy.md
---

# Front page and layout

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Edition or grid key, language, current front page and story status.
- Current version, worksheet, layout and presentation settings.

## Do

- Read the current state first: `grid-list`, `grid-worksheet`,
  `get-global-front-page`, `get-newspaper-layout`, `get-presentations`,
  `front-page-placements` and `blocks-status`.
- Use `grid-plan` or `grid-autoplan` to test a layout. Use `dry_run=true` or
  `grid-apply` with `draft=true` for a preview.
- Use published, approved stories only.
- Give `grid-apply` a short note. Keep the saved version.
- Use `grid-restore` or `restore-layout-version` as a safe rollback.
- Check the result and active version after a write.

## Don't

- Don't use filler, unapproved stories or held stories to fill a slot.
- Don't overwrite a newer page version without reading it first.
- Don't restore a layout without checking the latest version and date.
- Don't remove a section, ad cell or widget without operator intent.
- Don't change the global front page for one local desk when a desk page exists.
- Don't skip the note on `grid-apply`.

## Commands

`search-stories`, `get-global-front-page`, `save-global-front-page`,
`front-page-placements`, `get-newspaper-layout`, `save-newspaper-layout`,
`list-layout-versions`, `restore-layout-version`, `get-presentations`,
`save-presentation`, `blocks-status`, `save-blocks-settings`, `grid-list`,
`grid-worksheet`, `grid-plan`, `grid-autoplan`, `grid-apply`, `grid-create`,
`grid-restore`, `plan-front-page`, `get-story-importance`,
`list-important-stories`.

## Failure states

- Cell conflict or overlap: return to the plan.
- Stale version: read the latest and plan again.
- Held or unpublished story: exclude it and report.
