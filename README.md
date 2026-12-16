> Current suite (31 plugins): see `blank-desk/README.md` for the plugin list, the podcast player and checks.
> MCP server: `blank-desk/docs/mcp-server.md`. Hermes command map: `blank-desk/docs/hermes-command-map.md`.
> Operator notes: `blank-desk/docs/operator-release-notes-2026-12-16.md` and `blank-desk/docs/operator-command-notes.md`. Release zips: `blank-desk/dist/`.
> The `change-*` sections below are the older desk plugins kept for legacy compatibility.

Blank Desk — plain WordPress back office for one newspaper
==========================================================

This is one plain WordPress desk for a whole newspaper. It has 13
`change-*` desk plugins and a plain theme. It carries no paper theme.

The desk holds the news and the rules. A theme holds the look only.
A theme reads the desk through plain global `change_*` calls, behind
`function_exists()`. No theme file needs a desk file change.

Saved address: `http://127.0.0.1:8260`. `install.sh` moves it to the
host and port you give.

Sign-in: `deskadmin` / `change-local-desk`. Change the password before
the site leaves the computer.


Start it
--------

```bash
./install.sh desk 8181
```

It needs Docker. The first word is a name, the second a free port.

```
site   http://127.0.0.1:8181
admin  http://127.0.0.1:8181/wp-admin
rest   http://127.0.0.1:8181/wp-json
```

Stop it:

```bash
docker compose -p desk -f docker-compose.blank.yml down
docker compose -p desk -f docker-compose.blank.yml down -v   # drop data
```

Save it again from a running desk:

```bash
./save.sh desk            # writes blank-wp-content.tar.gz here
```

`save.sh` writes the files only. Dump the database by hand when it
changed.


What code is where
==================

Top of the folder
-----------------

| Path | What it is |
|---|---|
| `install.sh` | makes the stack, loads the database, unpacks the files, turns on every `change-*` plugin, moves the address |
| `save.sh` | copies `wp-content` out of the running desk into `blank-wp-content.tar.gz` |
| `docker-compose.blank.yml` | the stack: MariaDB, WordPress, one CLI helper; mounts `./change-bulk` |
| `php.ini` | the upload size, so a theme zip fits |
| `blank.sql.gz` | the saved database, 25 tables |
| `blank-wp-content.tar.gz` | the saved `wp-content`: plugins, themes, uploads |
| `manifest.txt` | what the saved site holds: versions, sizes, counts |
| `README.txt` | the long readme of the desk, feature by feature |
| `README.md` | this file: the map of the code |
| `theme-adapter/` | the tested `eclectic` theme files that call the desk; shows how a theme plugs in |
| `test-start-day.sh` | test of the payment start-day rule |
| `test-plan-stop.sh` | test of the cancel, failed payment and refund rules |
| `cbseo.jar` | a helper tool in the folder; the site does not load it |

Plugins — one folder each
-------------------------

Every plugin has a main file (`change-NAME.php`) that loads `inc/`.
The `change_*` calls a theme uses sit in `inc/api.php`. The `.zip`
file is the same plugin, ready to upload in Plugins.

### change-editorial 0.4.5
The marks of the editor, the roles, the starter content, the issue line.

| File | Job |
|---|---|
| `change-editorial.php` | the plugin head, loads `inc/` |
| `inc/api.php` | the plain `change_*` calls a theme prints |
| `inc/roles.php` | Writer, Section editor, Chief editor, Photo editor, Podcast producer, Ad manager |
| `inc/approval.php` | approve, give back, bulk approve |
| `inc/review.php` | the review list and its order |
| `inc/marks.php` | the story marks and the meta keys |
| `inc/sections.php` | the section fields, the menu, the section lead |
| `inc/starter.php` | makes the 7 sections, 7 pages and the issue line |
| `inc/starter-words.php` | the starter words in 36 languages |
| `inc/languages.php` | the language table of the issue line |
| `inc/desk.php` | the story stage, the reads, the desk data |
| `inc/settings.php` | Desk settings screen |
| `inc/helpers.php` | small shared helpers |

### change-blocks 0.7.0
The front page parts as blocks, shortcodes or calls, in 3 looks.

| File | Job |
|---|---|
| `change-blocks.php` | the plugin head |
| `inc/api.php` | `change_blocks()` and the 12 named calls, the shortcodes |
| `inc/blocks.php` | the block settings and defaults |
| `inc/render.php` | the markup of each block |
| `inc/query.php` | the story query of a block |
| `inc/looks.php` | traditional, light, dark |
| `inc/place.php` | a tape inside a place |
| `inc/market.php` | the market blocks and their fallback line |
| `inc/screen.php` | Articles -> Layout blocks |
| `inc/rest.php`, `inc/cli.php`, `inc/command.php` | REST, WP-CLI |
| `inc/setup.php`, `inc/helpers.php` | setup and helpers |

### change-ads 0.4.0
The own adverts, the network unit, the places, `ads.txt`.

| File | Job |
|---|---|
| `change-ads.php` | the plugin head |
| `inc/api.php` | `change_ad_place()` and the other calls |
| `inc/adverts.php` | the `change_ad` type and its fields |
| `inc/front.php` | prints the places, registers `[change_ad]`, `[change_advert]` |
| `inc/islands.php` | the advertising islands |
| `inc/settings.php` | Articles -> Advertising |
| `inc/languages.php` | the languages of an advert |
| `inc/api-rest.php`, `inc/cli.php` | REST and WP-CLI |
| `inc/helpers.php` | helpers |

### change-series 0.1.0
Series: reading order, the box, the page, the widget.

| File | Job |
|---|---|
| `change-series.php` | the plugin head |
| `inc/api.php` | `change_series_fields()` and the other calls |
| `inc/series.php` | the taxonomy `change_series`, the place of a story |
| `inc/box.php`, `inc/render.php` | the box and its markup |
| `inc/archive.php`, `templates/series.php` | the page of one series |
| `inc/shortcode.php` | the four shortcodes |
| `inc/widget.php` | the Series widget |
| `inc/screen.php` | Posts -> Series order and the box setting |
| `inc/words.php` | the words in the desk language |
| `inc/helpers.php` | helpers |

### change-readers 0.2.2
Reader accounts, the paywall, the plans, Stripe.

| File | Job |
|---|---|
| `change-readers.php` | the plugin head |
| `inc/api.php` | `change_plans()` and the other calls |
| `inc/paywall.php` | the cut, the box, the free paragraphs, the archive days |
| `inc/account.php` | the reader account page |
| `inc/saved.php` | the saved stories |
| `inc/subscribe-page.php` | the plans and the form |
| `inc/subscriptions.php` | the reader rows and the bulk actions |
| `inc/payments.php` | Stripe: keys, webhook, the start day and the stop rules |
| `inc/settings.php` | Prices and payment, Paywall, Reader settings |
| `inc/helpers.php` | helpers |

### change-episodes 0.2.2
The podcast: the type, the list, the player, the feed.

| File | Job |
|---|---|
| `change-episodes.php` | the plugin head |
| `inc/api.php` | `change_episode_player()` and the other calls |
| `inc/type.php` | the `podcast` type and its fields |
| `inc/front.php` | the player above the text, the archive |
| `inc/widget.php` | the Epizódok widget |
| `inc/feed.php` | `/feed/podcast/` |
| `templates/single-episode.php` | the fallback page of one episode |
| `inc/helpers.php` | helpers |

### change-seo 0.3.0
Search tags, schema, sitemaps, IndexNow, the audit.

| File | Job |
|---|---|
| `change-seo.php` | the plugin head |
| `inc/api.php` | `change_seo_fields()`, `change_seo_head()` |
| `inc/fields.php` | the search fields of a story |
| `inc/output.php` | the tags in the head |
| `inc/head-buffer.php` | puts the tags before `</head>` |
| `inc/auto.php` | fills the empty fields when a story goes live |
| `inc/audit.php`, `inc/score.php` | Site audit and the score |
| `inc/video.php` | the VideoObject of a story |
| `inc/settings.php` | Articles -> SEO settings |
| `inc/sitemap/engine.php` | the sitemap index |
| `inc/sitemap/posts.php`, `news.php`, `media.php`, `video.php` | one file each |
| `inc/sitemap/custom.php`, `rss.php`, `indexnow.php` | boxes, feed, IndexNow |
| `inc/sitemap/screen.php`, `cli.php` | the screen and WP-CLI |
| `inc/helpers.php` | helpers |

### change-market 0.4.0
Prices from public sources, and the market parts.

| File | Job |
|---|---|
| `change-market.php` | the plugin head |
| `inc/api.php` | `change_market_ticker()` and the other calls |
| `inc/data.php` | Nasdaq, CoinGecko, the European Central Bank; the transients |
| `inc/render.php` | the markup of each part |
| `inc/shortcode.php` | the market shortcodes |
| `inc/settings.php` | the Markets screen and the builder |
| `inc/embed.php` | the TradingView parts |
| `inc/helpers.php` | helpers |

### change-wire 0.1.0
The strip line and the edition switch.

| File | Job |
|---|---|
| `change-wire.php` | the plugin head |
| `inc/api.php` | `change_wire_strip()`, `change_wire_line()`, the editions |
| `inc/strip.php` | the whole line |
| `inc/name-days.php` | the name day |
| `inc/rates.php` | the exchange rates |
| `inc/weather.php` | the weather |
| `inc/editions.php` | paris, dubai, budapest and the cookie |
| `inc/helpers.php` | helpers |

### change-video 0.1.5
A YouTube or Vimeo film: card, popup, or inside the page.

| File | Job |
|---|---|
| `change-video.php` | the plugin head |
| `inc/api.php` | `change_video_player()` and the other calls |
| `inc/shortcode.php` | `[change_video]` |
| `inc/render.php` | the card, the popup, the player |
| `inc/embed.php` | the player address, the picture |
| `inc/auto.php` | a bare film link in the text |
| `inc/helpers.php` | helpers |

### change-bulk 0.1.0
Bulk approve and the language tag in the REST API. One file:
`change-bulk.php`. It is not in the tar; the stack mounts this folder.

### change-newspaper 0.3.0
The 36 city editions and the article table. In the saved files, not in
this folder as source.

### change-shield 0.1.0
The security of the desk, in `change-shield/` with `.zip`:

| File | Job |
|---|---|
| `change-shield.php` | the plugin head and settings |
| `change-shield-waf.php` | the web application firewall drop-in |
| `inc/firewall.php` | the firewall rules |
| `inc/brute.php`, `inc/loginsec.php` | brute force and login protection, 2FA |
| `inc/ratelimit.php`, `inc/blocking.php` | rate limits, IP and country block |
| `inc/scanner.php` | malware and file integrity |
| `inc/vuln.php` | the vulnerability check |
| `inc/traffic.php` | live traffic |
| `inc/audit.php`, `inc/alerts.php` | the audit log and alerts |
| `inc/headers.php`, `inc/hardening.php` | security headers, hardening |
| `inc/tables.php`, `inc/settings.php`, `inc/api.php`, `inc/helpers.php` | tables, screens, API, helpers |

Docs
----

| File | What it tells |
|---|---|
| `BLANK-DESK-FEATURES.md` | every call and shortcode a theme can use, plugin by plugin |
| `BLANK-DESK-BACKOFFICE.md` | the admin side, screen by screen |
| `NEWSPAPER-FEATURES.md` | the useful features, and free GPL tools for the rest |
| `PLAN-PLAIN-GLOBAL.md` | the plan: every desk call a plain global function |
| `PLAN-BLOCKS.md` | the plan of the front page blocks |
| `PLAN-SEO.md` | the plan of the search data |
| `MOVE-TO-DESK-PROMPT.md` | the brief for a new theme |
| `CHANGE-SHIELD-WORK-LOG.md` | the work log of the shield plugin |

Inside the site
---------------

| Item | Job |
|---|---|
| `cowboy-mcp` | MCP server for an AI agent; inert until a person approves it |
| `classic-editor` | the old post screen |
| `simple-history` | who changed what |
| `query-monitor` | slow queries while you test |
| `health-check` | find the plugin that breaks a page |
| `enable-media-replace` | swap a photo in place |
| `regenerate-thumbnails` | rebuild image sizes |
| `safe-svg` | allow SVG files |
| `wordpress-importer` | Tools -> Import |
| `ipsum` (theme) | a plain theme; the desk ships with it active |
| `akismet` | comment spam filter |

The desk and the theme
----------------------

The desk decides what exists. The theme decides how it looks.

A theme may print the desk calls, or print its own markup from the same
data. A theme must not save content, make a section, change an option or
register a post type. No theme call needs a namespace or a meta key read
by hand.

Start a theme from section 12 of `BLANK-DESK-FEATURES.md`: the checklist
of a new theme.
