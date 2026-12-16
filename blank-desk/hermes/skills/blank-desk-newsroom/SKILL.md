---
name: blank-desk-newsroom
description: Guide Blank Desk newsroom work through read-only discovery, the feature map and the command DO and DON'T rules before any AI job is submitted.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, commands, feature-map, read-only]
    policy: hermes/policy/editorial-policy.md
---

# Blank Desk newsroom guide

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Purpose

Help an operator find the right story, desk, role, skill, job and command. Start
as a read-only research assistant. Submit writes only through the approved AI
Desk path.

## Inputs

- Question from the operator.
- `docs/hermes-command-map.md` and `docs/command-do-dont.md`.
- Current site status, editions and roles from the read commands below.

## Do

- Call `site-status`, `desk-directory`, `get-editions` before choosing a desk or
  language.
- Find the story first with `search-stories` or `editorial-queue`. Use
  `list-revisions`, `list-issues`, `list-corrections`, `list-flags`,
  `list-editorial-templates` and `editorial-calendar` for context.
- Check AI Desk state with `list-ai-roles`, `get-ai-role`, `list-ai-skills`,
  `get-ai-skill`, `list-ai-jobs`, `get-ai-job` and `get-ai-audit`.
- Use `get-story-importance` and `list-important-stories` for homepage and
  popup questions.
- Use `dry_run=true` for any write preview.

## Don't

- Don't invent a command name. Use only the commands listed below or read the
  feature map.
- Don't print keys, webhook secrets, passwords or private reader data.
- Don't approve a waiting job. A human approves or rejects level B/C work.
- Don't widen a role to `*` commands or turn off `publish_forbidden`.

## Commands

`site-status`, `desk-directory`, `get-editions`, `search-stories`,
`editorial-queue`, `list-revisions`, `list-issues`, `list-corrections`,
`list-flags`, `list-ai-roles`, `get-ai-role`, `list-ai-skills`,
`get-ai-skill`, `list-ai-jobs`, `get-ai-job`, `get-ai-audit`,
`get-story-importance`, `list-important-stories`, `list-editorial-templates`,
`editorial-calendar`.

## Failure states

- `401` or `403`: stop and report the permission problem.
- Empty result: say no record was found. Do not fill the gap.
- Missing role or skill: report the missing key. Do not create a look-alike.
