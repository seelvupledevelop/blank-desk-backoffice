---
name: blank-desk-breaking-popup
description: Check story importance and breaking popup rules, preview the card and submit only eligible popup requests for human approval.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, breaking, popup, approval]
    policy: hermes/policy/editorial-policy.md
---

# Breaking popup approval

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Published story ID, desk, language, importance record and popup settings.
- Current popup queue and history.

## Do

- Call `get-story-importance` and `get-popup-settings` before a request.
- Call `preview-popup` to check the card text and target.
- Call `list-popup-queue` to avoid duplicate requests for one story.
- Call `request-popup` only for an eligible published story. The request goes
  into the editor approval queue.
- Use `cancel-popup` with the exact `popup_id` or `story_id` when withdrawing.
- Use `save-popup-settings` only after checking the global and per-desk rules.

## Don't

- Don't send a breaking popup for a draft, held, rejected or unverified story.
- Don't force a popup for a story with a weak or disputed claim.
- Don't auto-approve a popup request.
- Don't overwrite per-desk rules with global defaults without checking impact.
- Don't inflate story importance or popup flags to bypass the queue.
- Don't cancel the wrong story's popup.

## Commands

`search-stories`, `get-story-importance`, `set-story-importance`,
`list-popup-queue`, `preview-popup`, `request-popup`, `cancel-popup`,
`get-popup-settings`, `save-popup-settings`.

## Failure states

- `not_published` or `not_eligible`: stop and report.
- Duplicate active popup: cancel or reuse only with operator direction.
- Sensitive story: hold for the editor-in-chief.
