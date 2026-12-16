---
name: blank-desk-audience-stats
description: Read site, audience, referral, newsletter and headline test totals without personal data and report only what the data shows.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, analytics, audience, read-only]
    policy: hermes/policy/editorial-policy.md
---

# Audience and statistics

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Date window, desk, language and metric question.
- Current site, statistics, readers, newsletter and job status.

## Do

- Call `site-status`, `site-stats`, `seo-status`, `readers-summary` and
  `newsletter-status` as needed.
- State the date window and the metric definition with each number.
- Compare like periods and note when a small sample is weak.
- Use aggregate totals only.
- Report when data is missing or delayed.

## Don't

- Don't expose e-mail addresses, tokens, IP addresses or individual reader
  records.
- Don't claim causation from a correlation or a traffic jump.
- Don't turn a self-selected poll or small sample into a representative result.
- Don't write changes from this read-only skill.
- Don't invent or round numbers to make a trend look stronger.

## Commands

`site-status`, `site-stats`, `seo-status`, `readers-summary`, `dunning-status`,
`list-referrals`, `newsletter-status`, `market-status`, `wire-status`,
`list-social-jobs`, `list-job-queue`, `list-important-stories`, `headline-ab`.

## Failure states

- No data for the window: say so. Do not estimate.
- Permission error: stop and report.
