---
name: blank-desk-corrections
description: Review correction wording and affected languages, preserve revisions and keep correction records clear and visible.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, corrections, revisions]
    policy: hermes/policy/editorial-policy.md
---

# Corrections desk

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Story ID, affected language variants and current revision IDs.
- Old and new facts with source evidence.
- Existing correction log.

## Do

- Read `list-corrections`, `list-revisions` and `list-issues` first.
- Check every affected language variant before drafting a correction.
- State what was wrong and what is right. Use the word "correction".
- Keep the original story ID and revision history.
- Draft the correction as a revision through `propose-revision`.
- Note the affected social posts, newsletters, captions and graphics so a human
  can correct them too.

## Don't

- Don't quietly overwrite the story.
- Don't use "minor edit", "clarifies" or "fixes" for a factual error.
- Don't create a new story to replace a corrected one.
- Don't overwrite a newer editor revision without checking it.
- Don't correct one language and leave required variants wrong.
- Don't add a correction without source evidence.

## Commands

`search-stories`, `list-corrections`, `list-revisions`, `propose-revision`,
`list-issues`.

## Output

Correction note, list of affected locales, required revisions and a list of
downstream items for human follow-up.

## Failure states

- Missing evidence: do not draft a correction.
- Stale revision: stop and recheck.
