=== blank-desk-newsdesk ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPL-2.0-or-later

Multi-desk local-news pipeline for one Blank Desk WordPress install with 36 local desks.

== Description ==
MariaDB job queue with atomic claims, stage workers (collect, rewrite, publish), one real default RSS feed
URL per edition desk plus fixture and RSS sources, a configurable OpenAI-compatible AI provider with a
deterministic local stub, daily quota (20 by default)
with shortfall log, per-desk publish lock, review list for terminal failures, JSON story intake through
CLI, REST and the Blank Desk admin upload screen, and WP-CLI entry points.

== Commands ==
wp bd-news intake --file=story.json [--job-key=<key>] [--no-run]
wp bd-news run-desk --desk=rome --day=2026-12-15 --limit=20 --concurrency=6
wp bd-news run-all --desks=roster --day=2026-12-15 --limit=20 --concurrency=12 --stagger-ms=30000
wp bd-news worker --stage=rewrite --desk=rome --day=2026-12-15
wp bd-news status --desk=rome --day=2026-12-15
wp bd-news reviews [--resolve=<id>]
wp bd-news roster
wp bd-news purge --desk=rome --day=2026-12-15
wp bd-news install

== JSON intake ==
Fields: desk, language, section, title, lead, body, quotes (text/speaker/role/source objects), tags,
source_url, date, content_hash (optional, computed when omitted), optional job_key.
REST: POST /wp-json/blank-desk/v1/newsdesk/intake (edit_posts capability).
Admin: Blank Desk > Newsdesk intake (upload or paste JSON).

== Env / options ==
BD_AI_PROVIDER=auto|http|stub (option bd_ai_provider), BD_AI_BASE_URL (bd_ai_base_url), BD_AI_MODEL (bd_ai_model),
BD_AI_API_KEY (bd_ai_api_key), BD_AI_TIMEOUT (bd_ai_timeout); env wins over options.
BD_NEWS_SOURCE=auto|fixture|rss (option bd_news_source), BD_NEWS_FEEDS='{"rome":["https://.../feed.xml"]}'
(extra/override URLs; option bd_news_feeds overrides a desk default), BD_NEWS_FIXTURE_COUNT.
Default feeds: bd_news_default_feeds() has one real RSS URL per edition desk.
BD_WP_ROOT (worker bootstrap, default /var/www/html)

== Tests ==
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-newsdesk.php --allow-root
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake.php --allow-root
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake-install.php --allow-root
