=== Blank Desk Story Importance ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Stores one importance record per story: tier, score, reasons, evidence, popup flag and homepage weight. Works alone with any theme.

== Description ==
Each story gets one importance record. The word "tier" means the importance level: routine, notable, important or breaking.

The record holds:
* tier (routine, notable, important, breaking)
* score from 0 to 100
* reasons list
* evidence list (links or notes)
* popup_allowed flag and popup_priority
* popup_expires_at (UTC)
* homepage_weight from 0 to 100

The table wp_bd_story_importance is the source of truth. Post meta holds a fast cache for theme reads. The plugin has no front-end output. Other plugins and themes read the record with bd_importance_get( $story_id ) and the filter bd_importance_should_popup.

== Admin ==
* Story edit screen: Story Importance box with tier, score, reasons, evidence, popup flag, popup priority, popup expiry, homepage weight and Reset to automatic.
* Blank Desk > Story Importance (or its own menu when Blank Desk Core is off): list of recent records with a tier filter.

== Hooks ==
* Action: bd_importance_changed ( $story_id, $record, $previous, $source )
* Filter: bd_importance_should_popup ( $allowed, $story_id, $record )
* Filter: bd_importance_post_types ( default array('post') )
* Webhook event: story.importance_changed (through blank-desk-automation when it is active)

== Helpers ==
* bd_importance_get( $story_id ): record array
* bd_importance_set( $story_id, $input, $actor, $source ): record or WP_Error
* bd_importance_clear( $story_id, $actor, $source ): cleared record or WP_Error
* bd_importance_list( $args ): list of records with story title, status and URL
* bd_importance_should_popup( $story_id ): bool

== Hermes / MCP commands ==
Join the command registry when Blank Desk Automation is active:
* get-story-importance (read)
* set-story-importance (write)
* list-important-stories (read)
* clear-story-importance (destructive, needs confirm=true)
* list-story-pins, set-story-pin, clear-story-pin (front page, section optional)
* list-section-pins, set-section-pin, clear-section-pin (seven main topic pages)
* pinpoint-section-stories, curate-section-pages (hourly section pin ranking)
* curate-front-pages, refresh-reading-mix, translation-gaps

Section pins use the section keys world, public-life, economy, culture, opinion, science and sport. The hourly WP-Cron event bd_section_curate_hourly runs curate-section-pages. Hermes runs the same job through its eclectic-highlight-sections cron job.

== Tables ==
bd_story_importance: one row per story. Unique key story_id. Uninstall drops the table, the options and the post meta cache.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-story-importance/tests/live-story-importance.php --allow-root
