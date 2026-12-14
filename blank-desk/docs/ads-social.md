# Ads and social (BD-503)

## Ads
- Slot registry: `bd_ad_slot_registry()`. Five slots, each with the sizes it allows and where it sits:
  `front_top` (728x90, 320x50), `front_grid` (300x250, 336x280), `front_rail` (160x600, 300x600, 300x250),
  `front_bottom` (728x90, 320x50), `story_after_article` (300x250, 336x280). The last one names its block
  boundary: `core/paragraph`. `bd_ad_slot_sizes()` and `bd_ad_slot_label()` read the same list.
- Two stores, one precedence. Table `bd_ad_placements` holds the real ads and wins. Option `bd_ad_slots` is
  the older single-slot path and stays as the fallback. `bd_ad_slot_html($name,$ctx)` (alias
  `bd_ad_render_ad`) checks the table first, then the option.
- `bd_ad_placements` columns: `id`, `edition` (the desk code), `language`, `slot`, `size`, `campaign`,
  `network`, `unit`, `house` (0/1), `active`, `weight`, `start_at`, `end_at`, `created_at`.
  Index `pick (slot, edition, language, active)` and `window_end (end_at)`. The table is created with
  `dbDelta` on activation and once on `plugins_loaded` for an existing site.
- Selecting one ad: `bd_ad_placement_for($slot,$ctx)` runs one prepared query for active rows inside their
  date window, ordered by `weight` DESC then `id` ASC, and keeps the first row whose desk and language match
  (an empty row field means any). One memo per request, so a page never repeats the query.
- Render draws nothing unless the row is active, the slot name is known, the unit is set and the size is in
  the slot's list. House rows print a link with `rel="sponsored noopener"`; the unit must be an `http(s)`
  URL, else the link goes to the home page. Nothing is ever hidden in a placeholder.
- Block boundary: a `render_block` filter appends the `story_after_article` ad after the first
  `core/paragraph` block of one published `bd_story`, once per page. It never runs in admin, AJAX or REST,
  never runs for a draft, and never puts an ad inside a block.
- `/ads.txt`: rewrite rule `^ads\.txt$`, query var `bd_ads_txt`, one `template_redirect` handler. Body from
  option `bd_ads_txt_lines`: one record per line, `#` comments and empty lines dropped, tags and control
  characters stripped. `text/plain; charset=utf-8`, `Cache-Control: public, max-age=300`, and `404` when
  the option is empty. Never put a secret in it: the file is public.
- Admin: Blank Desk > Ads. Slot forms need the front-page right or a site admin. Placement and `ads.txt`
  edits need `manage_options`. Every write has a nonce and writes an audit row.
- `bd_placements` is a different table: the editorial front-page layout (edition, language, slot,
  story_ids, layout_token), read by `change_front_plan()`. It is not an ad table.

## Social
- Social posts are queued as jobs (kind=social_post, status=queued). Live posting is not automated.
- Manual post step: an operator reads the queued job (target URL, edition, language) and posts manually, then marks the job done via the job table or re-runs cron after marking.
- No live posting. No provider keys used.
