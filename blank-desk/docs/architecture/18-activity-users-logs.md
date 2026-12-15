# 18 Activity and User Logs

Status: built 2026-12-15. Both plugins implement the events below. Live proof: live-activity-plugin 17/0, live-user-log 24/0, full gate 48 suites 1,452/0 on staging and plain.

## 1. Two plugins, two homes

Two plugins already exist. Do not make a third.

- `blank-desk-activity` owns what people click and do.
  Table: `bd_activity`. Writer: `bd_activity_record()`.
- `blank-desk-users` owns login and auth events.
  Table: `bd_login_log`. Writer: `bd_users_record()`.
- `bd_audit` owns operational audit events.
  It is not part of this plan. It stays untouched.

One event has one home. Never write the same event to two homes.

Simple History is optional. It is not installed. It is not copied.
It does not replace the revision, approval or AI-command audit trail.

## 2. What activity stores

Activity stores user, writer, editor and AI actions. It stores what
the person clicked and did, in plain words.

Events shipped: `story_saved`, `story_trashed`, `media_added`, `front_saved`, `story_submitted`, `story_approved`, `review_changes`, `story_published`, `story_unpublished`, `story_retracted`, `story_workflow`, `ai_command`, `settings_saved`, desk/issue/bulk/ads/newsletter/retention/entitlement clicks (event name per admin_post action), plus the `bd_activity_event` extension action fired inside `bd_activity_record()` for future plugins.

Events to add, in this order:

1. AI commands: Hermes and Cowboy command name, desk, result.
   The command arguments are never stored.
2. Review actions: submit, request changes, approve.
   The note text is never stored.
3. Desk actions: issue create, issue status, bulk plan, bulk execute.
4. Settings saves: editions, front page, ads, retention.
5. Media actions: upload, delete, rights change.
6. Future plugins: one call, `bd_activity_record([...])`.
   The row stores only the keys in the allow list.
   Any other key is dropped.

One row stores: user id, event name, target id, short description,
desk, IP, context, time. No post body. No form body. No password.
No token. No mail body.

## 3. What the user log stores

The user log stores login attempts and auth events only.

Results today: `ok`, `fail`, `reset`, `logout`.

Events to add, in this order:

1. Registration: `registered`.
2. Email verification: `verified`, `verify_failed`.
3. MFA: `mfa_ok`, `mfa_fail`.
4. Password change: `password_changed`.
5. Session end by admin: `session_revoked`.

One row stores: user id, result, reason code, hash of the login name,
IP, time. The login name is a SHA-256 hash. It is never plain text.
No password is read, stored or compared.

## 4. GDPR rules

Minimal data. Store no more than the list above.

- No password, token, mail body or post body in either log.
- IP is stored for security only. It is never shown on a public page.
- Retention: 180 days for both logs. The purge runs once a day.
- Export: a reader can download their own rows.
  The activity export and the login export already exist in part.
  Both must work before release.
- Erase: when a reader is erased, their rows are anonymised.
  User id becomes 0. IP is cleared. The row count stays.
- No cross-site tracking. No third-party send.

## 5. Screens

- Activity log screen: who, action, target, desk, description, time.
  Read only. Nobody edits a row.
- Logins screen: result, who, reason, IP, time.
  Read only.
- REST: `GET /blank-desk/v1/activity` and `GET /blank-desk/v1/logins`.
  Admin only. Already built.

## 6. Tests to build

Live tests in each plugin:

1. An admin sees the screen. A subscriber is refused.
2. A story save writes one activity row. Title and body are not stored.
3. An AI command writes one activity row. Arguments are not stored.
4. A login writes one `ok` row. A failed login writes one `fail` row.
5. The login name in the row is a 64 char hash, not plain text.
6. No password value appears in either table.
7. Purge deletes rows past 180 days and keeps newer rows.
8. Export returns only the reader's own rows.
9. Erase anonymises the reader's rows.

## 7. Open items, not built

- A per-user activity page for readers.
- Charts and counts by desk.
- Alert on many failed logins for one name.
- Simple History install. Not planned. Our two plugins are the owners.
