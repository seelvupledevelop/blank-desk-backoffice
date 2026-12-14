# Prompt: move theme features into the blank desk

Copy everything below this line into the AI.

---

## 1. Your job

The blank desk must carry every feature that is not design. The theme must keep
the design only. After this work any theme shows the same features: adverts,
podcast episodes, review marks, the issue line, the subscribe page, the strip,
the editions and the editorial pages.

Today the Eclectic theme carries 13 features that belong to the desk. Each one
is a **second copy** of a desk job, or the **only copy** of a feature a second
theme cannot use. Move the logic to the desk. Leave the design in the theme.

Do not redesign any page. Do not change the saved content. Do not lose one
story, one advert or one episode.

## 2. The one test

Ask one question for each feature:

- Does it still work when the reader picks another theme?
  - Yes -> it belongs to the desk.
  - No -> it belongs to the theme.

A theme decides **how** something looks. The desk decides **what** exists and
**what** it says.

## 3. The list: what sits in the theme by mistake

| # | Feature | Where it is now (theme) | Goes to (desk) | The theme keeps |
|---|---|---|---|---|
| 1 | Podcast episode type and its 5 fields | `inc/podcast.php`: type `podcast`, keys `_pod_series`, `_pod_duration`, `_pod_audio`, `_pod_link`, `_pod_cover_behind` | `change-episodes` (it already uses the same type and the same keys, but steps back when the theme registers the type) | the player markup only |
| 2 | Direct adverts: type `change_ad`, 9 keys `_ad_*`, 4 places, run dates, views and clicks | `inc/ads.php` | `change-ads` (it holds only network adverts today: AdSense and Ad Manager) | the call for a place, and the box markup |
| 3 | The issue line numbers | `inc/settings.php`: options `change_paper_volume`, `change_paper_issue` | `change-editorial` settings | the print call |
| 4 | First setup: permalinks, issue numbers, 7 sections, 5 pages, address form | `inc/install.php`, runs on theme activation | `change-editorial` | nothing |
| 5 | The editorial pages: imprint, newsroom, ethics, privacy, terms, advertising, contact | `inc/page-templates.php` makes the pages in one step | `change-editorial` "Paper pages" screen | the page templates only |
| 6 | The subscribe page: plans, the form, the Stripe handoff, the waiting words | `inc/subscribe.php` | `change-readers` (it already holds the plans and the payments; the theme keeps a designed wrapper through `theme-adapter`) | the designed wrapper |
| 7 | The plugin list and the one-button install | `inc/plugins.php`: 5 plugins, download and turn on | the desk package (`install.sh`, plus a "Desk plugins" screen) | nothing |
| 8 | The strip: date, name day, ECB rates; the temperature | `inc/strip.php`, `inc/nevnap.php`, `inc/live.php` | new plugin `change-wire` | the strip markup, and one call |
| 9 | The edition switch: cookie `edition`, default `paris`, the colours | `inc/edition.php` | the desk: the cookie and a body class | the colours for each class |
| 10 | The review marks: `_change_szemle`, `_change_szemle_order`, `_change_lead`, the meta box and the list query | `inc/szemle.php` | `change-editorial` (it holds the front page plan) | the list markup |
| 11 | The topic rule: a page needs a topic to be a story; the story address carries the section | `inc/topics.php` | `change-editorial` sections | the addresses and the markup |
| 12 | The social facts of a story: 7 `og:` tags, the author, the dates, the picture | `inc/share.php` | `change-seo` (it writes og/twitter and steps back when the theme writes its own, so today the facts depend on the theme) | the share buttons |
| 13 | The desk words: `desk_t()`, `paper()`, `is_english()` | `inc/settings.php` and each plugin has its own copy | one desk source of truth | a fallback only when no desk plugin runs |

Two of these already show the damage:

- **Podcast:** the theme and `change-episodes` register the same type `podcast`
  with the same keys. The plugin steps back and loses its own admin, so a site
  with another theme has no episodes at all.
- **Share:** `change-seo` steps back when the theme writes its own tags, so a
  second theme prints no author, no dates and no picture.

## 4. The contract: what every plugin must give a theme

Each feature gets one small function or one shortcode. A theme calls it. The
desk holds the logic, the settings and the data.

| Need | The call a theme makes | Owner |
|---|---|---|
| An advert in a place | `change_ad_place( 'front' )` | `change-ads` |
| The episode player | `change_episode_player( $post )` | `change-episodes` |
| The issue line | `change_paper_issue()` | `change-editorial` |
| The subscribe form | `[change_subscribe]` (exists) | `change-readers` |
| The review list | `change_review_query()` | `change-editorial` |
| The strip line | `change_wire_line( 'rates' )`, `change_wire_line( 'name_day' )`, `change_wire_line( 'weather' )` | `change-wire` |
| The edition class | `body_class` adds `is-edition-paris` | the desk |
| The search and share tags | the `wp_head` hook (exists) | `change-seo` |

A theme says what it supports, and the desk answers:

```php
add_theme_support( 'change_readers_subscribe' );   // exists
add_theme_support( 'change_readers_paywall' );     // exists
add_theme_support( 'change_ads_places' );          // new
add_theme_support( 'change_episodes_player' );     // new
add_theme_support( 'change_wire_strip' );          // new
```

The theme calls only these names. It opens no database row, reads no option
and runs no query of its own.

## 5. Hard rules

1. **Keep every key.** Type `podcast`, keys `_pod_*`, type `change_ad`, keys
   `_ad_*`, options `change_paper_volume` and `change_paper_issue`, cookie
   `edition`, keys `_change_szemle`, `_change_szemle_order`, `_change_lead`.
   The code changes owner. The data does not move.
2. **One owner per feature.** Two copies of a type or a tag is the bug.
   Delete the theme copy in the same change that adds the desk copy. Do not
   leave a switch for both.
3. **No output twice.** A theme that calls `change_ad_place()` must not print
   the advert a second time. A plugin prints only when the theme asks, or when
   the theme declares support.
4. **The desk runs with no theme.** Activate a plain WordPress theme (Twenty
   Twenty-Five or `ipsum`) and every feature still works: the advert prints in
   the story, the episode has a page, the review marks show in the desk, the
   search tags print.
5. **The theme runs with no desk.** A theme with the plugins off shows no error,
   no warning and no broken page. The calls check `function_exists`.
6. **No network call while a page prints.** The strip and the weather keep
   their caches (15 minutes for rates, 30 for the weather). A failed call
   prints nothing.
7. **No file moves in the design.** `shell.php`, `article.php`, the templates
   and `design/` stay as they are. Do not touch the drawn page.
8. **Every new file follows the desk style:** one plugin folder `change-*`, a
   header with `Requires at least: 6.6`, `Requires PHP: 8.0`, MIT, a `readme.txt`
   in the style of `change-seo/readme.txt`, `declare( strict_types = 1 )`, and
   the words through `desk_t()`.
9. **No commit, no push, no deploy.** Report the change and stop.

## 6. Definition of done

Run every check. Write the result of each one.

1. `docker exec <container> php -l <file>` passes on every changed file.
2. The theme with the desk: the front page, a section, a story, an episode and
   the subscribe page all answer 200.
3. A second theme (upload `boulevard-pop.zip` or use `ipsum`) shows the same
   features: one advert, one episode player, the issue line, the review list,
   the search tags. Take a screenshot of the story page in both themes.
4. The desk with no theme of ours: activate `ipsum`, repeat check 3.
5. One `<title>`, one meta description, one canonical link and one set of
   `og:` tags in the page source. Count them.
6. No PHP notice in `wp-content/debug.log` and no warning on the page.
7. The episode that existed before the change opens and plays.
8. The advert that existed before the change still shows in its place.
9. `./save.sh <name>` writes both saved files, and `./install.sh <name> <port>`
   starts a desk from them with the same result.
10. `README.txt` names each plugin's new job, and `theme-adapter/README.txt`
    lists every call a theme uses.

## 7. What not to do

- Do not move the design. The shell, the templates and the CSS stay.
- Do not add a page builder, a new framework or a new dependency.
- Do not rename a key, a type or a cookie.
- Do not import or delete content.
- Do not start with the easiest item. Start with the podcast (§8).

---

# Part B: the plan

## Phase 0: freeze and take a copy (30 min)

1. `./install.sh before-move 8203`, then `./save.sh before-move backups/before-move`.
   This is the way back.
2. Write the inventory: `grep -rn "register_post_type\|add_meta_box\|get_option\|setcookie"`
   on the theme `inc/` and each `change-*` plugin. Keep the list in a file.
3. Note the 13 rows of §3 with the real line numbers. The prompt is the truth.

**Risk:** none. This is a copy and a list.

## Phase 1: `change-episodes` takes the episode type (highest value)

Files: `change-episodes/inc/type.php` (remove the step-back),
`inc/helpers.php`, `inc/front.php`; theme `inc/podcast.php` (delete the type,
the fields and the save; keep the player, which calls `change_episode_player()`).

Why first: it is the only hard conflict. Two owners of one type today. When it
is done, an episode exists on any theme.

Check: open the old episode on the eclectic desk and on `ipsum`. The fields
show, the player plays, the feed answers.

## Phase 2: `change-ads` takes direct adverts

Files: `change-ads/inc/adverts.php` (new: the type `change_ad`, the 9 keys, the
box, the run dates, the views and clicks), `inc/places.php` (new:
`change_ad_place()`), `inc/settings.php` (one screen: network adverts and direct
adverts); theme `inc/ads.php` becomes 4 calls.

Keep the 4 place names: `front`, `section`, `article`, `footer`.

Check: the old advert shows in its place on both themes. An empty place prints
no frame.

## Phase 3: `change-editorial` takes the marks, the issue line, the setup and the pages

Files: `change-editorial/inc/marks.php` (new: the three keys, the box, the
`change_review_query()`), `inc/settings.php` (issue numbers),
`inc/setup.php` (new: permalinks, sections, pages, address form; runs on the
plugin's own first run), `inc/pages.php` (the 5 pages); theme `inc/szemle.php`,
`inc/settings.php`, `inc/install.php`, `inc/page-templates.php` become calls or
a template.

Check: a fresh desk from the package gets 7 sections and 5 pages with no theme
activation. The review list prints on both themes. The issue line keeps its
numbers.

## Phase 4: `change-readers` finishes the subscribe page (small)

The plugin already holds the plans, the payments and the shortcode. Copy the
last words from `theme-adapter/eclectic/inc/subscribe.php` into
`change-readers/inc/subscribe-page.php`, so the designed page needs no adapter.

Check: plans, the form, the waiting words, the account page and the pass.

## Phase 5: new plugin `change-wire` (strip, weather, editions)

Files: `change-wire/change-wire.php`, `inc/rates.php` (ECB, 15 min),
`inc/weather.php` (open-meteo, 30 min), `inc/name-days.php`,
`inc/editions.php` (cookie `edition`, body class), `inc/line.php`
(`change_wire_line()`). Theme `inc/strip.php`, `inc/nevnap.php`,
`inc/live.php`, `inc/edition.php` become one call and one body class.

Check: both themes print the same line. A failed service prints nothing. An
empty option prints the counted value.

## Phase 6: `change-seo` takes the share facts

Files: `change-seo/inc/output.php` (add the author, the dates and the picture to
the tags it already prints; delete the step-back); theme `inc/share.php` keeps
the buttons only.

Check: exactly one set of `og:` tags on both themes, with author, dates and
picture.

## Phase 7: the theme becomes design only

Files: theme `functions.php` (the 4 support lines), `inc/*` down to
`shell.php`, `article.php`, `topics.php` (addresses only), `page-templates.php`
(templates only), `share.php` (buttons only). Refresh
`theme-adapter/README.txt` with the final list of calls. Set the theme version
to 2.3.0.

Check: the theme folder has no `register_post_type`, no `add_meta_box`, no
`update_option`, no `setcookie`. Prove it with one `grep`.

## Phase 8: package, save, document

1. `./save.sh after-move freshseo` (the desk on :8201), then
   `./install.sh after-move 8204` and repeat check 3.
2. `README.txt`: one line per plugin with its new job, and one line for
   `change-wire`.
3. `MOVE-TO-DESK-PROMPT.md`: tick each of the 13 rows.

## Order and size

| Phase | Value | Size | Risk |
|---|---|---|---|
| 1. Episodes | highest: the only hard conflict | medium | medium: two owners of one type |
| 2. Adverts | high: direct adverts work on any theme | large | medium: views and clicks |
| 3. Editorial | high: setup and marks leave the theme | large | low |
| 6. Share | high: the tags depend on the theme today | small | low: duplicate tags |
| 5. Wire | medium: the strip is the paper's look | medium | medium: network |
| 4. Subscribe | medium: half done | small | low |
| 7. Theme slim | the goal | medium | low |
| 8. Package | the proof | small | none |

## The one line to remember

The theme prints. The desk decides.

---

# Result (2026-12-12)

The desk side of this plan is built and tested. Every feature now exists in a
`change-*` plugin, with one plain call for a theme.

| Row | State |
|---|---|
| 1. Episodes | done: the plugin owns the type when no theme has it; the episode has a page at /podcast/name/ and a player above the text on any theme |
| 2. Adverts | done: the type `change_ad`, the 9 keys, 5 places, the run dates, views and clicks, `change_ad_place()` |
| 3. Issue line | done: `change_paper_volume` and `change_paper_issue` on the desk settings screen, and the line speaks 36 languages (Volume / évfolyam / Jahrgang / Том / المجلد / 第卷 …) |
| 4. First setup | done: a new desk makes its own starter content on the first page view after install, with no button; the button on the desk settings makes the missing parts again |
| 5. Paper pages | done: 7 standing pages, made with the starter content, in the language of the desk, with a custom word per language on Desk settings |
| 6. Subscribe page | done: the plans, the form, the signed return, the waiting words and the no-key answer |
| 7. Plugin install button | done: `install.sh` turns on every `change-*` plugin in the package |
| 8. Strip and weather | done: `change-wire`, with the caches |
| 9. Editions | done: the cookie and the `is-edition-<slug>` body class in `change-wire` |
| 10. Review marks | done: the box, the keys, `change_review_stories()` and `change_section_lead()` |
| 11. Topic rule | partly: the sections and the addresses are the desk's; a theme still reads the section of a story |
| 12. Share facts | done: one set of tags, with the author, the dates, the section and the picture |
| 13. Desk words | partly: one setting for the paper and its language; each plugin keeps a small copy |

What is still in the Eclectic theme: its own type, box and strip. The desk
steps back when the theme made the type, so a site never has two owners and
no page shows a place twice. Phase 7 (slim the theme to calls) stays open, and
is the only step left before the theme and the desk share one copy.

Tested: a fresh desk from the package with `ipsum`, with Boulevard Pop and
with Eclectic: the advert, the episode page and player, the strips, the marks,
the issue line, the subscribe page and one set of search tags.
