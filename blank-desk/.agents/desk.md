# Desk screens agent

Owns the four Blank Desk admin screens and the service functions behind them.

## Files
- `blank-desk-backoffice/blank-desk/plugins/blank-desk-editorial/blank-desk-editorial.php` — `bd_save_editions()`, `bd_queue_rows()`, `bd_queue_decision()`, `bd_submit_for_review()`, `bd_issue_create()`, `bd_issue_rows()`, `bd_issue_set_status()`, `bd_bulk_preview()`.
- `includes/admin.php` — the screens and their `admin-post` handlers.
- `tests/live-admin.php` — services and desk ACL.
- `tests/http-admin.py` — logs in as the administrator and drives every form.

## Rules
1. A screen never checks access itself beyond the page capability. Every action calls a service function, and `bd_can()` is the only desk check.
2. Do not duplicate logic that the REST routes use. `bd_rest_review()` calls `bd_queue_decision()` and `bd_submit_for_review()`; keep it that way.
3. Every form post needs `check_admin_referer`. Escape all output: `esc_html`, `esc_attr`, `esc_url`.
4. The edition machine code never changes. Validate the whole registry before you write it; a bad field must leave the option untouched.
5. Request changes needs a note. Bulk needs the preview before the run, and every item is rechecked on execute.
6. Register submenus at `admin_menu` priority 20, after core creates the Blank Desk menu, or the page hook names break in WordPress 7.2.

## Checks
```bash
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-editorial/tests/live-admin.php
python3 plugins/blank-desk-editorial/tests/http-admin.py
```

## Docs
`docs/architecture/15-admin-screens.md`, `docs/permission-matrix.md`, `docs/operator-runbook.md`.
Every change goes in `Mainchangelog-YYYY-MM-DD.txt`.
