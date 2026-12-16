---
name: blank-desk-review-edit
description: Review each story and locale variant against source evidence and return pass, needs_review or reject with clear reason codes.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, review, editing, approval]
    policy: hermes/policy/editorial-policy.md
    contract: hermes/schemas/article-contract.json
---

# Review and edit stories

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Story ID, desk, language, revision and contract fields.
- Fact sheet and source references.
- Current queue, issues, corrections and flags.

## Do

- Call `editorial-queue`, `list-revisions` and `search-stories` before review.
- Check facts, names, numbers, dates, attribution and headline strength.
- Check originality: reject copied sequences and patchwriting.
- Check that all required language variants exist and pass.
- Use `headline-ab` for headline tests and report the data, not a hunch.
- Give a precise reason code for every `needs_review` or `reject`.
- Use `dry_run=true` before any revision, approval or bulk plan.
- Treat bulk plans as plans. Execute only with a human-controlled `job_id` and
  digest.

## Don't

- Don't return `pass` on missing or invalid input.
- Don't approve your own job or bypass a human hold.
- Don't edit public copy to hide a factual problem. Hold or reject it.
- Don't approve a story with a missing required locale.
- Don't use `execute-plan` without the exact saved digest.

## Commands

`search-stories`, `editorial-queue`, `list-revisions`, `list-issues`,
`list-corrections`, `list-flags`, `headline-ab`, `approve-story`,
`propose-revision`, `bulk-approve`, `bulk-publish`, `execute-plan`,
`find-duplicate-stories`.

## Output

`pass`, `needs_review` or `reject`, with reason codes and a short review note.
