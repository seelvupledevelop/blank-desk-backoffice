---
name: blank-desk-ops-backup-security
description: Check security, backups, migrations, webhooks, consent, mail, privacy requests and job queues, and preview every destructive change.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, operations, backup, security, audit]
    policy: hermes/policy/editorial-policy.md
---

# Operations, backup and security

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Site health, plugin, backup, migration, webhook, mail, consent, privacy and job
  status.
- Change request with exact target and human owner.

## Do

- Read first: `site-status`, `security-status`, `list-plugins`, `list-backups`,
  `migration-status`, `list-compat-runs`, `list-webhooks`,
  `list-failed-deliveries`, `consent-status`, `mail-status`,
  `list-privacy-requests`, `list-memberships`, `list-job-queue`.
- Use `dry_run=true` before every write. Destructive commands also need
  `confirm=true` after a human decision.
- Take a backup before migration, plugin-state or layout-restore work.
- Test migrations on rows with `dry_run=true` first.
- Use `replay-delivery` only after checking the failed payload and endpoint.
- Retry a job only after you understand the error.

## Don't

- Don't run `run-migration`, `trigger-backup`, `consent-purge`,
  `set-plugin-state` or `replay-delivery` without a human approval and the
  required confirm flag.
- Don't deactivate security, automation, MCP or core plugins on a live site.
- Don't bypass webhook signatures or replay duplicates blindly.
- Don't print secrets, keys, full e-mail addresses or private data.
- Don't purge records outside the retention rule.
- Don't change consent wording to trick readers.
- Don't create duplicate jobs after a timeout. Check first.

## Commands

`site-status`, `security-status`, `list-plugins`, `set-plugin-state`,
`list-backups`, `trigger-backup`, `migration-status`, `list-compat-runs`,
`run-migration`, `audit-tail`, `list-webhooks`, `list-failed-deliveries`,
`replay-delivery`, `consent-status`, `consent-settings-save`, `consent-purge`,
`mail-status`, `list-privacy-requests`, `list-memberships`, `list-job-queue`,
`cancel-job`, `retry-job`, `save-editions`, `save-series`,
`save-popup-settings`.

## Failure states

- Low disk, lock or bad rows: stop and report.
- `confirm_required` or `412`: preview, get human approval, then retry once with
  `confirm=true`.
- Bulk failure: report the error and escalate.
