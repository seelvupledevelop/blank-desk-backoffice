---
name: blank-desk-desk-routing
description: Route one story to the correct desk and languages, check duplicates and local impact, and avoid double publishing.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, routing, duplicates, desks]
    policy: hermes/policy/editorial-policy.md
---

# Desk routing and duplicate check

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Purpose

Decide which desk and language editions should carry a story. A place name alone
is not local impact. A direct effect on the city, its people or its institutions
is local impact.

## Inputs

- Story ID, title, summary, source references and event date.
- Edition registry and desk directory.
- Existing stories and queue entries.

## Do

- Call `get-editions` and `desk-directory` before you choose a desk.
- Call `find-duplicate-stories` with the exact working title. Use
  `search-stories` for a wider check.
- Read `editorial-queue`, `list-issues`, `list-revisions`, `list-memberships`
  and `list-flags` for context.
- Record a short local-impact reason for every secondary edition.
- Count copies of one wire report as one source.

## Don't

- Don't route a story only because the city name appears in it.
- Don't create a second story for an event already in the queue or archive.
- Don't assume every edition publishes in the same language.
- Don't use `list-memberships` or `list-crowdfund` data in public copy.

## Commands

`search-stories`, `get-editions`, `desk-directory`, `find-duplicate-stories`,
`editorial-queue`, `list-issues`, `list-revisions`, `list-memberships`,
`list-crowdfund`, `list-flags`.

## Output

Desk code, required locales, duplicate result, local-impact reason and source
count. Hold any uncertain route for a human decision.
