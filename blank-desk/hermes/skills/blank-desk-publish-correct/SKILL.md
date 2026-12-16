---
name: blank-desk-publish-correct
description: Create drafts, run review, publish only approved stories at the approved revision, and apply visible corrections without new story IDs.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, publish, corrections, approval]
    policy: hermes/policy/editorial-policy.md
---

# Publish and correct

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Approved story ID, desk, language, revision and review decision.
- Story body, sources, tags and correction evidence.
- Site URL, permitted target, pause state and human approval.

## Do

- Read the queue, story and revision before you act.
- Use the normal flow: `create-draft` -> review -> `approve-story` ->
  `publish-story`.
- Confirm the story is approved, not held, and at the expected revision before
  publish.
- Check the publication pause before publish.
- Correct every affected language variant. Keep the story ID and keep a clear
  correction note.
- Check the published result and audit row after a write.
- Use `dry_run=true` before uncertain writes.

## Don't

- Don't publish a draft, held, rejected or unverified story.
- Don't publish without a human approval decision.
- Don't bypass the publication pause, target check or revision check.
- Don't overwrite a newer editor revision without checking it.
- Don't create a new story for a correction.
- Don't hide a factual error with "minor edit" or "clarifies".
- Don't retry a failed publish without checking whether it already ran.

## Commands

`search-stories`, `editorial-queue`, `list-revisions`, `list-corrections`,
`create-draft`, `propose-revision`, `approve-story`, `publish-story`,
`bulk-approve`, `bulk-publish`, `execute-plan`.

## Failure states

- `paused`: stop. Report the pause state.
- `stale_revision`: recheck the story. Do not force.
- `needs_review`: send back for human review.
- `401` or `403`: stop and report.
