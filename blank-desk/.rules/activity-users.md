# Rule: Activity and User Logs

- Two owners only. `blank-desk-activity` owns clicks and actions (table `bd_activity`). `blank-desk-users` owns logins and auth (table `bd_login_log`). `bd_audit` owns operational audit. One event, one home. Never write the same event twice.
- Simple History is optional and uninstalled. Do not copy its code. It does not replace the audit trail.
- Allow list only. Activity stores: user id, event, target, description, desk, IP, context, time. User log stores: user id, result, reason, login hash, IP, time.
- No password, token, mail body, post body or form body in either log. Login name is a SHA-256 hash, never plain text.
- Retention 180 days for both logs. Purge runs once a day.
- A reader can export only their own rows. Erase anonymises rows: user id 0, IP cleared.
- Screens are read only. Only an administrator can read them. Check capability and nonce on every write.
- Future plugins log with one call: `bd_activity_record([...])`. Unknown keys are dropped. Every row also fires `bd_activity_event` (event, actor, target) so future plugins can observe without writing their own log.
- Sources: AI commands come from the `bd_ai_command` action (command name and surface only, never arguments). Settings saves come from `updated_option` for `bd_*` options (option name only, never the value). Review events come from story status changes. Desk clicks come from `admin_post_*` (ids only).
- User log results: `ok`, `fail`, `reset`, `logout`, `registered`, `verified`, `verify_failed`, `mfa_ok`, `mfa_fail`, `password_changed`, `session_revoked`. Login name is stored only as a hash; the raw name never reaches the row.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
