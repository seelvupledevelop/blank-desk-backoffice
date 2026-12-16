---
name: blank-desk-moderation
description: Read the comment moderation queue without private reader data, apply plain rules and flag risky cases for a human.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, moderation, community, read-only]
    policy: hermes/policy/editorial-policy.md
---

# Community moderation

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Comment queue result, story context and existing flags.
- House moderation rule from the operator.

## Do

- Use `comment-queue` to read author name, comment text, status and counts.
  The tool excludes e-mail and IP data.
- Apply the same rule to every commenter.
- Check the story context and flags before you classify a comment.
- Report spam, threats, private data, doxxing and harassment for a human.
- Record the reason for every recommendation.

## Don't

- Don't expose reader e-mail addresses, IP addresses or private data.
- Don't punish a lawful viewpoint or retaliate against criticism.
- Don't invent comments or reader messages.
- Don't approve or delete comments through this read-only skill.
- Don't treat a reader tip as a verified fact.

## Commands

`comment-queue`, `activity-tail`, `search-stories`, `list-flags`.

## Output

A short moderation list with comment IDs, reason and recommended human action.

## Failure states

- Missing context: hold for a human moderator.
- Legal, safety or privacy risk: escalate.
