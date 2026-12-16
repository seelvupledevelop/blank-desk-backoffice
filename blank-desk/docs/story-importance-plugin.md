# Blank Desk Story Importance (PulseDesk)

Plugin folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-story-importance/`
Sale name: `Wordpress-Story-Importance--PulseDesk` ("Story Importance")
Version: 1.0.0
Requires: WordPress 6.5+, PHP 8.2+
Standalone: yes. It has no required sibling plugin file. It uses Blank Desk
screens and commands when those plugins are active, and neutral fallbacks on
any other theme or setup.

## What it does

- One importance record per story: tier (`routine`, `notable`, `important`,
  `breaking`), score 0-100, reasons, evidence, `popup_allowed`,
  `popup_priority` 0-100, `popup_expires_at` (UTC), `homepage_weight` 0-100,
  `manual`, revision, `importance_version`, `updated_by` and timestamps.
- Table `wp_bd_story_importance` is the source of truth. Post meta holds a fast
  cache for theme reads.
- The story edit screen shows a **Story Importance** box with all fields and
  **Reset to automatic**.
- A **Story Importance** screen lists recent records with a tier filter. It is
  a sub-menu of Blank Desk when core is active, or its own menu when it is not.
- No front-end output. Other plugins and themes read the record through
  helpers and filters.

## Storage

Table `bd_story_importance`: one row per story, unique key `story_id`, keys
`desk_tier` and `score_updated`. Uninstall drops the table, the options and the
post meta cache. Define `BD_IMPORTANCE_KEEP_DATA` true to keep the records.

Desk and language come from the story meta `bd_edition` and `bd_language`.

## Helpers

- `bd_importance_get( $story_id )` — record array (`exists` is false when no row).
- `bd_importance_set( $story_id, $input, $actor, $source )` — partial save,
  returns record or `WP_Error`.
- `bd_importance_clear( $story_id, $actor, $source )` — remove record and cache.
- `bd_importance_list( $args )` — filter by desk, language, tier, `min_score`,
  `popup_allowed`, status, `days`, `limit`.
- `bd_importance_should_popup( $story_id )` — true when the record exists,
  `popup_allowed` is on, the story is published and the expiry is not past.

## Hooks

- Action `bd_importance_changed( $story_id, $record, $previous, $source )`
- Filter `bd_importance_should_popup( $allowed, $story_id, $record )`
- Filter `bd_importance_post_types` (default `['post']`)
- Webhook event `story.importance_changed` through `blank-desk-automation`

## Commands

Join the one command registry when `blank-desk-automation` is active:

| Command | Kind | Ability | What it does |
|---|---|---|---|
| `get-story-importance` | read | `importance:read` | Read one record. |
| `set-story-importance` | write | `importance:write` | Save a partial or full record. |
| `list-important-stories` | read | `importance:read` | List records with filters. |
| `clear-story-importance` | destructive | `importance:write` | Remove a record. Needs `confirm=true`. |

Guard scopes added: `importance:read`, `importance:write`.

## Files

- `blank-desk-story-importance.php` — bootstrap and constants
- `src/Model.php` — pure validation, clamping, tier map and popup rule
- `includes/store.php` — table install, get/set/clear/list, meta cache, hooks
- `includes/admin.php` — meta box, save handler and overview screen
- `includes/commands.php` — Hermes/MCP command registrations
- `assets/admin.css` — small neutral admin styles
- `tests/live-story-importance.php` — live checks

## Check

```sh
wp eval-file wp-content/plugins/blank-desk-story-importance/tests/live-story-importance.php --allow-root
```
