# Legacy compatibility inventory

This file is the written inventory required by the compatibility module. The code in `plugins/blank-desk-compat/blank-desk-compat.php` defines every helper and every legacy shortcode named here, so old theme code never fatals. Preserved helpers delegate to the current service. Replaced helpers use the new owner or return the new route. Retired helpers exist but return an empty value and make no write.

Inventory source: the `change-*` folders in `blank-desk-backoffice/`, 99 `change_*` helpers and 30 legacy shortcodes. Status is checked by `plugins/blank-desk-compat/tests/live-compat.php`.

## Helpers

| Legacy helper | Status | Current owner or behaviour |
|---|---|---|
| `change_account_url()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_ad_island()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_ad_island_choice()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_ad_island_html()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_ad_place()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_ad_place_html()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_blocks_ad()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_blocks_cards()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_carousel()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_grid()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_headliner()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_headlines()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_look()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_blocks_market_quotes()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_market_ticker()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_place()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_blocks_quote()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_render()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_blocks_section_head()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_text()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_blocks_ticker()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_can_approve()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_episode_fields()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_episode_player()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_episodes()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_episodes_list()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_front_plan()` | preserved | `bd_placements` read |
| `change_market_calendar()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_chart()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_coins()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_convert()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_heatmap()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_news()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_market_news_ticker()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_market_quote()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_market_quotes()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_market_screener()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_market_ticker()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_migrate_log()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_article()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_article_count()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_articles()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_edition()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_newspaper_editions()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_newspaper_english_mirror()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_export_json()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_import_json()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_newspaper_url()` | preserved | `bd_story_url()` |
| `change_paper_issue()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_paper_issue_text()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_paper_language()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_paper_languages()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_paywall_box()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_paywall_cut()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_paywall_locked()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_plans()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_reader_member()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_refusal_text()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_rest_gate()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_review_stories()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_save_gate()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_section_fields()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_section_lead()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_sections()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_seo_fields()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_seo_head()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_seo_indexnow_state()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_seo_news_sitemap_url()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_seo_sitemap_url()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_box()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_box_html()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_fields()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_list()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_nav()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_series_posts()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_shield_country()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_shield_is_blocked()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_shield_scan()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_starter_word()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_story_fields()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_story_image()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_story_reads()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_subscribe_page()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_subscribe_url()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_video_embed_url()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_video_platform()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_video_player()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_video_popup()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_video_thumb()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_wire_edition()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_wire_editions()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_wire_line()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_wire_strip()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_writer_rights()` | replaced | delegates to the current module service; safe empty when the optional module is absent |
| `change_xmlrpc_after()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_xmlrpc_methods()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_xmlrpc_mw_edit()` | retired | defined for old themes; returns an empty value and writes nothing |
| `change_xmlrpc_wp_edit()` | retired | defined for old themes; returns an empty value and writes nothing |

## Shortcodes

| Legacy shortcode | Status | Current owner or behaviour |
|---|---|---|
| `[change_ad]` | replaced | `bd_ad_slot_html()` |
| `[change_advert]` | replaced | `bd_ad_slot_html()` |
| `[change_calendar]` | retired | empty |
| `[change_cards]` | replaced | presentation/block output when available, else empty |
| `[change_carousel]` | replaced | presentation/block output when available, else empty |
| `[change_chart]` | retired | optional market module absent |
| `[change_coins]` | retired | optional market module absent |
| `[change_convert]` | retired | optional market module absent |
| `[change_editions]` | replaced | `/Editions/` link |
| `[change_episode_player]` | replaced | podcast audio element or feed URL |
| `[change_episodes]` | replaced | podcast feed URL |
| `[change_grid]` | replaced | presentation/block output when available, else empty |
| `[change_headliner]` | replaced | presentation/block output when available, else empty |
| `[change_headlines]` | replaced | presentation/block output when available, else empty |
| `[change_heatmap]` | retired | optional market module absent |
| `[change_market_news]` | retired | optional market module absent |
| `[change_market_quotes]` | retired | optional market module absent |
| `[change_market_ticker]` | retired | optional market module absent |
| `[change_news_ticker]` | retired | optional market module absent |
| `[change_quote]` | replaced | presentation quote block when available, else empty |
| `[change_quotes]` | retired | optional market module absent |
| `[change_readers_account]` | replaced | `/account/` link |
| `[change_readers_saved]` | replaced | `/account/saved/` link |
| `[change_screener]` | retired | optional market module absent |
| `[change_section_head]` | replaced | presentation section heading when available, else empty |
| `[change_series_box]` | replaced | presentation series block when available, else empty |
| `[change_series_list]` | replaced | presentation series block when available, else empty |
| `[change_series_nav]` | replaced | presentation series block when available, else empty |
| `[change_series_posts]` | replaced | presentation series block when available, else empty |
| `[change_subscribe]` | replaced | `/subscribe/` link |

## Migration path

The module implements the full path, not only a document:

1. `bd_compat_migration_plan($rows)` is a dry run. It validates `old_id`, title, edition and language, and reports `create`, `skip` or `error` without writing.
2. `bd_compat_migration_apply($rows, $uid)` creates `bd_story` drafts with `bd_legacy_id` and `bd_compat_run` meta, keeps old ids in the story meta, and writes a validated redirect for an optional `old_url`.
3. `bd_compat_migration_verify($rows)` reports each old id as found or missing.
4. `bd_compat_migration_rollback($runId, $uid)` deletes only the stories and redirects created by that run and marks the run `rolled_back`. The last 20 run logs stay in `bd_compat_runs`.

The operator procedure is in `docs/operator-runbook.md`. The tests in `plugins/blank-desk-compat/tests/live-compat.php` cover the dry run, apply, idempotence, verify and rollback.
