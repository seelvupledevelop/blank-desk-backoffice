=== Blank Desk Breaking Popup ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Bottom-right breaking news popup with an editor approval queue, per-desk rules, history, Hermes/MCP commands and events. Works alone with a story ID.

== Description ==
A popup request names one published story. The request enters the pending editor queue. An editor approves or rejects it and sets its expiry time. An approved popup shows on the matching local desk landing page and that desk's article pages in the same language, until it expires.

The card matches the Ad & Tracker Notice: bottom-right corner, theme colours and fonts, top accent line, close button, Escape key and per-story device memory. It is not modal and never covers the cookie banner or the Ad & Tracker Notice.

Default scope: matching local desk landing page and desk article pages, same language. Never admin, REST, feeds, previews, 404, drafts, private or trashed stories, Global/World pages or another desk.

Rules per desk: enabled switch, minimum importance tier, cooldown minutes, quiet hours (site time), default expiry minutes, max popups per session and optional level A breaking auto-approval.

When Story Importance is active, the story tier comes from its importance record. Without it, the request tier or breaking is used.

== Admin ==
* Popup > Queue: pending requests with approve/reject, expiry and note; approved live popups with cancel.
* Popup > Rules: global defaults and per-desk rules with a static preview.
* Popup > History: processed requests with state, reviewer, expiry, shown and dismissed times.

Capabilities: bd_manage_popup (rules, granted to administrators) and bd_approve_popup (approve, reject, cancel; granted to administrators and editors). When AI Desk is active, bd_ai_can_approve() is also used.

== Hooks ==
* Action: bd_popup_requested ( $record, $source )
* Action: bd_popup_approved ( $record, $actor, $source )
* Action: bd_popup_rejected ( $record, $actor, $note )
* Action: bd_popup_cancelled ( $record, $actor, $note )
* Action: bd_popup_shown ( $record )
* Action: bd_popup_dismissed ( $record )
* Action: bd_popup_settings_saved ( $desk, $settings, $actor, $source )
* Filter: bd_popup_allowed_context ( $allowed )
* Filter: bd_popup_current_view ( $view )
* Filter: bd_popup_front_record ( $record, $view )
* Webhook events: popup.requested, popup.shown, popup.dismissed (through blank-desk-automation when active)

== Helpers ==
* bd_popup_request( $story_id, $input, $actor, $source ): record or WP_Error
* bd_popup_approve( $popup_id, $actor, $expires_at, $note ): record or WP_Error
* bd_popup_reject( $popup_id, $actor, $note ): record or WP_Error
* bd_popup_cancel( $popup_id, $actor, $note ): record or WP_Error
* bd_popup_list( $args ): list of records with story title, status and URL
* bd_popup_get( $popup_id ): record or null
* bd_popup_settings( $desk ): effective rules
* bd_popup_save_settings( $desk, $input, $actor, $source ): settings or WP_Error
* bd_popup_should_show( $view ): bool
* bd_popup_front_record( $view ): front popup record or null
* bd_popup_preview_payload( $story_id, $args ): preview fields and HTML
* bd_popup_record_event( $popup_id, $story_id, $event ): reader shown/dismissed event

== Hermes / MCP commands ==
Join the command registry when Blank Desk Automation is active:
* list-popup-queue (read, popup:read)
* request-popup (write, popup:write)
* cancel-popup (write, popup:write)
* get-popup-settings (read, popup:read)
* save-popup-settings (write, popup:write)
* preview-popup (read, popup:read)

== Tables and options ==
* Table bd_popup_queue: one row per request, with story, desk, language, tier, state, requester, reviewer, expiry and reader event times.
* Option bd_popup_settings: global defaults plus per-desk overrides.
* Option bd_popup_schema and bd_popup_caps_version: install stamps.
Uninstall drops the table, options and capabilities.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-breaking-popup/tests/live-breaking-popup.php --allow-root
