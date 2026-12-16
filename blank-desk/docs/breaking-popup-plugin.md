# Blank Desk Breaking Popup (FlashDesk)

Plugin folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-breaking-popup/`
Sale name: `Wordpress-Breaking-Popup--FlashDesk` ("Breaking Popup")
Version: 1.0.0
Requires: WordPress 6.5+, PHP 8.2+
Standalone: yes. It works alone with a story ID. It uses the Blank Desk
importance tier when `blank-desk-story-importance` is active, joins the command
registry when `blank-desk-automation` is active, uses Guard scopes when
`blank-desk-guard` is active, and uses `bd_ai_can_approve()` when
`blank-desk-ai-desk` is active. It has neutral fallbacks on any other theme.

## What it does

A popup request names one published story. The request enters a pending editor
queue. An editor approves or rejects it and sets the expiry time. An approved
popup shows as a small bottom-right card on the matching local desk landing
page and that desk's article pages in the same language, until it expires.

The card shows the desk label, headline, short lead and a "Read story" link.
The reader can close it with the close button or Escape. Dismissal is
remembered per story on that device.

Card style matches the Ad & Tracker Notice: bottom-right corner, theme colours
and fonts, top accent line, same card shape, border, shadow and button style,
neutral fallback colours on other themes. It is not modal.

## Scope and rules

Default scope:
- matching local desk landing page and that desk's article pages;
- same language;
- never admin, REST, feeds, previews, 404, drafts, private or trashed stories;
- never Global/World pages or another desk;
- never the story the reader is already reading.

Per-desk rules (option `bd_popup_settings`, global defaults plus desk
overrides):
- `enabled` — default on;
- `min_tier` — routine, notable, important or breaking (default breaking);
- `cooldown_minutes` — default 15;
- `quiet_start` and `quiet_end` — site time HH:MM, empty means off;
- `expiry_minutes` — default expiry from approval, default 240;
- `max_per_session` — default 3;
- `auto_approve_level_a_breaking` — default off. When on, a level A request
  for a breaking story is approved at once. All other requests wait for an
  editor.

Cooldown and max-per-session are enforced on the reader device with
`localStorage` and `sessionStorage`. The server enforces enabled, minimum
tier, quiet hours, expiry and scope.

When Story Importance is active and has a record for the story, its tier is
used. Without it, the request tier or breaking is used.

## Approval flow

- Request enters `pending`.
- Approve sets `approved`, reviewer, review time, note and expiry (given by the
  editor, or default expiry minutes from the desk rule).
- Reject sets `rejected` and never shows the popup.
- Cancel sets `cancelled` for a pending or approved request.
- Approved rows whose expiry passes move to `expired` and are hidden.

Capabilities: `bd_manage_popup` (rules; administrator) and `bd_approve_popup`
(approve, reject, cancel; administrator and editor). When AI Desk is active,
`bd_ai_can_approve()` is also accepted. Chief and section editor memberships
count as approvers.

## Admin screens

- **Popup > Queue** — pending requests with expiry and note, Approve and Reject;
  approved live popups with shown/dismissed times and Cancel.
- **Popup > Rules** — global defaults and per-desk rules with a static preview.
- **Popup > History** — processed requests with state filters, reviewer, expiry
  and reader activity.

## Tables and options

- Table `bd_popup_queue`: story, desk, language, tier, state, requester,
  reviewer, expiry, shown_at, dismissed_at, timestamps.
- Option `bd_popup_settings`: `defaults` and `desks` maps.
- Options `bd_popup_schema`, `bd_popup_caps_version`: install stamps.
- Uninstall drops the table, options and capabilities. Define
  `BD_POPUP_KEEP_DATA` true to keep the queue rows.

## REST route (namespace `blank-desk/v1`)

- `POST /breaking-popup/event` — public reader event with `popup_id`,
  `story_id` and `event` (`shown` or `dismissed`). Only approved requests for
  their own published story accept events. Stores first shown/dismissed time
  and emits `popup.shown` or `popup.dismissed`.

## Hooks

- Actions: `bd_popup_requested`, `bd_popup_approved`, `bd_popup_rejected`,
  `bd_popup_cancelled`, `bd_popup_shown`, `bd_popup_dismissed`,
  `bd_popup_settings_saved`.
- Filters: `bd_popup_allowed_context`, `bd_popup_current_view`,
  `bd_popup_front_record`.
- Webhook events: `popup.requested`, `popup.shown`, `popup.dismissed`.

## Helpers

- `bd_popup_request( $story_id, $input, $actor, $source )`
- `bd_popup_approve( $popup_id, $actor, $expires_at, $note )`
- `bd_popup_reject( $popup_id, $actor, $note )`
- `bd_popup_cancel( $popup_id, $actor, $note )`
- `bd_popup_cancel_for_story( $story_id, $actor, $note )`
- `bd_popup_list( $args )`, `bd_popup_get( $popup_id )`, `bd_popup_counts()`
- `bd_popup_settings( $desk )`, `bd_popup_save_settings( $desk, $input, $actor, $source )`
- `bd_popup_should_show( $view )`, `bd_popup_front_record( $view )`
- `bd_popup_notice_html( $record )`, `bd_popup_preview_payload( $story_id, $args )`
- `bd_popup_record_event( $popup_id, $story_id, $event )`

## Hermes / MCP commands

Join the command registry when Blank Desk Automation is active:
- `list-popup-queue` (read, popup:read)
- `request-popup` (write, popup:write)
- `cancel-popup` (write, popup:write)
- `get-popup-settings` (read, popup:read)
- `save-popup-settings` (write, popup:write)
- `preview-popup` (read, popup:read)

Guard scopes: `popup:read`, `popup:write`.

## Tests

```
wp eval-file wp-content/plugins/blank-desk-breaking-popup/tests/live-breaking-popup.php --allow-root
```

The live test covers table shape, commands, settings, request validation,
approval, rejection, cancel, auto-approval, expiry, front scope and rules,
card markup, REST events, webhook outbox, admin screens and cleanup.
