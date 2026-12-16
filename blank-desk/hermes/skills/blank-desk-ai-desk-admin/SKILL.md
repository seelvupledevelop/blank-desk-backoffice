---
name: blank-desk-ai-desk-admin
description: Administer AI Desk roles, skills, jobs, approvals and audit records with least privilege, unlimited daily default (0 = no cap) and no self-approval.
version: 1.0.1
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, ai-desk, governance, audit]
    policy: hermes/policy/editorial-policy.md
---

# AI Desk governance

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Role or skill key, level, desk, command allowlist, language limits and daily
  limit.
- Job ID, policy result, before/after diff and approver note.

## Do

- Read before every change: `site-status`, `list-ai-roles`, `get-ai-role`,
  `list-ai-skills`, `get-ai-skill`, `list-ai-jobs`, `get-ai-job`,
  `get-ai-audit`.
- Keep the default daily limit unlimited (0 = no cap) for every role across all desks.
- Keep the role's command list narrow. Keep `publish_forbidden` true unless the
  site owner approves a publish role in writing.
- Keep `byline: AI` and human approval rules intact.
- Check job state and policy reasons before you retry or resubmit.
- Give a clear approval or rejection note. Approve only with human approval
  rights and never approve your own job.
- Use `dry_run=true` before a role, skill or job write.

## Don't

- Don't widen a role to `*` commands to bypass policy.
- Don't add a daily limit cap without owner approval.
- Don't approve your own job or mass-approve waiting jobs.
- Don't disable the audit log, webhook signature or approval gate.
- Don't print keys, secrets or private payloads.
- Don't delete roles, skills or audit records from this skill.

## Commands

`site-status`, `list-ai-roles`, `get-ai-role`, `save-ai-role`,
`list-ai-skills`, `get-ai-skill`, `save-ai-skill`, `sync-ai-skills`,
`list-ai-jobs`, `get-ai-job`, `submit-ai-job`, `approve-ai-job`,
`reject-ai-job`, `get-ai-audit`, `audit-tail`, `list-plugins`.

## Failure states

- `stale_policy` or `skill_version_mismatch`: sync the map and skills again.
- `daily_limit`: report and wait. Do not raise the limit without approval.
- `blocked` job: report the policy reasons. Do not retry unchanged.
