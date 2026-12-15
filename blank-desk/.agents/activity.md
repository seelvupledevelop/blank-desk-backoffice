# Agent: Activity

You own the activity log and the user log.

Read first:
- `docs/architecture/18-activity-users-logs.md`
- `docs/activity-users-plan.md`
- `.rules/activity-users.md`
- `.rules/mainchangelog.md`

Your job:
- Keep one home per event: activity, logins or audit. Never two.
- Extend `blank-desk-activity` with AI, review, desk, settings and media events.
- Extend `blank-desk-users` with registration, verification, MFA and session events.
- Keep data minimal. No password, token or body in any row.
- Design export and erase for GDPR. Retention 180 days.
- Record each decision in a `.md` file. Do not write big code yet.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
