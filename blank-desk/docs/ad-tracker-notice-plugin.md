# Blank Desk Ad & Tracker Notice (ClearDesk)

Plugin folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-ad-tracker-notice/`
Sale name: `Wordpress-Ad-Tracker-Notice--ClearDesk` ("Ad & Tracker Notice")
Version: 1.2.0
Requires: WordPress 6.5+, PHP 8.2+
Standalone: yes. It has no required sibling plugin file. It uses Blank Desk
options and screens when those plugins are active, and neutral fallbacks on
any other theme.

## What it does

- Checks two things on each request:
  - Advert block: Blank Desk Blocks is active, `change/blocks-ad` is
    registered and it is not switched off on the Layout blocks screen.
  - Statistics tracker: Blank Desk StatDesk is active, the consent gate is
    present and the beacon script exists.
- When either check is on, readers get a floating notice in the bottom-right
  corner. It tells them what is on, shows how to limit ads and tracking with
  exact Google Chrome settings, and recommends Privacy Badger and Ghostery.
- Dismissal is stored in localStorage for 7 days on that device. The notice
  has a close button, "I understand" and Escape.
- The notice uses the active theme CSS variables when present and a neutral
  card fallback on other themes.
- Admins get a warning notice, one-time setup advice and an "Ad & Tracker"
  screen under Blank Desk.

## Filters

- `bd_atn_advert_block_enabled`, `bd_atn_advert_block_detail`
- `bd_atn_tracker_enabled`, `bd_atn_tracker_detail`

## Files

- `blank-desk-ad-tracker-notice.php` — bootstrap and constants
- `includes/detect.php` — checks for the advert block and statistics tracker
- `includes/notice.php` — reader-facing floating notice
- `includes/admin.php` — admin warning and Ad & Tracker screen
- `assets/notice.css`, `assets/notice.js`, `assets/admin.css`, `assets/img/`
- `tests/live-ad-tracker-notice.php` — live checks

## Check

```sh
wp eval-file wp-content/plugins/blank-desk-ad-tracker-notice/tests/live-ad-tracker-notice.php --allow-root
```

No database table is created. `uninstall.php` removes the option key used by
future versions.
