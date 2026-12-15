# Activity and User Logs Plan

Status: plan only. No new code yet.
Date: 2026-12-15.

## Why no new plugin

The request asks for a plugin that logs every user, writer, editor
and AI action, plus a separate user part for logins.

Both already exist:

- `blank-desk-activity` (table `bd_activity`) logs clicks and actions.
- `blank-desk-users` (table `bd_login_log`) logs logins.

A new plugin would write the same events twice. That breaks the
one-home rule. So this plan extends the two plugins. It does not
make a third plugin. Simple History stays optional and uninstalled.

## Build stages

### Stage 1 — Activity events

- AI commands, review actions, desk actions, settings saves, media actions.
- One call per event: `bd_activity_record([...])`.
- Allow list only. No body, no password, no token.
- Live tests: one row per action, no body stored, subscriber refused on screen.

### Stage 2 — User log events

- Registration, email verification, MFA, password change, session revoke.
- Hash of login name only. No plain address in the row.
- Live tests: one row per result, hash is 64 chars, no password in the table.

### Stage 3 — GDPR export and erase

- Reader export returns only their own activity and login rows.
- Erase anonymises rows: user id 0, IP cleared.
- Retention purge at 180 days, tested with old and new rows.

### Stage 4 — Release

- Admin screens stay read only.
- Full two-stack gate. Dist and sale zips rebuilt.
- Changelog and docs updated with the real counts.

## Size estimate

- No new folder. Two folders grow.
- About 4 new hook files, one per stage.
- Two live test files grow by about 9 checks each.
- This plan plus `docs/architecture/18-activity-users-logs.md`.

## Rules for the build

- Read `.rules/activity-users.md` before work.
- One event, one home. Activity, logins or audit. Never two.
- Minimal data. Allow list only. No secrets in any row.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
- No push, no production, no real email or payment without approval.

## Decision needed from the operator

1. Retention days: 180 planned. Shorter or longer?
2. IP in activity rows: kept for security, or drop it?
