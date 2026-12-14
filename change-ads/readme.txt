=== Change Ads ===
Contributors: change
Tags: advertising, adverts, video, video background, adsense, ad manager
Requires at least: 6.6
Tested up to: 6.6
Requires PHP: 8.0
Stable tag: 0.4.0
License: MIT
License URI: https://opensource.org/licenses/MIT

The advertising of the paper: named places of the page, filled from the desk,
with a video, a moving background, a picture, a text or a network unit. Works
with any theme.

== Description ==

An **island** is a named place of the page. The desk decides what runs there
and on which pages. A theme only names the place, so the same island shows on
every theme.

The plugin also holds the own adverts of the desk (place, picture or text, a
link, the first and the last day, views, clicks), Google AdSense or Google Ad
Manager units, a test box without an account, and `ads.txt`.

== The names a theme uses ==

Print one place:

    <?php change_ad_place( 'header' ); ?>

The same place as a string:

    $html = change_ad_place_html( 'header' );

The island only, without the network fallback:

    <?php change_ad_island( 'header' ); ?>

An action, for a theme that builds its page first:

    do_action( 'change_ad_place', 'header' );

Markers a design may keep:

    <!--render:ad:header-->
    <div data-change-island="header"></div>

A shortcode, anywhere:

    [change_ad place="header"]

The places: `header`, `front`, `section`, `article`, `article_top`,
`article_middle`, `article_bottom`, `footer`, and `skin` (a full-page moving
background behind the content).

The styles: `.change-advert`, `.change-advert--<place>`,
`.change-advert--<format>`, `.change-advert__body`, `.change-advert__video`,
`.change-advert__video--embed`, `.change-advert__motion`,
`.change-advert__motion--drift|sweep|grain`, `.change-advert__img`,
`.change-advert__note`, `.change-advert__brand`, `.change-advert__link`,
`.change-advert__label`, `.change-advert-skin`.

The variables a theme sets on `.change-advert`: `--island-height`,
`--island-radius`, `--island-ratio`, `--island-speed`.

The filters: `change_ads_show`, `change_ads_island_html`,
`change_ads_island_places`.

The calls a theme may make in PHP: `change_ad_island_html( $place )`,
`change_ad_island_choice( $id, 'post' | 'term' )`.

== The fields of an advert ==

Post meta, one prefix `_ad_`:

* `_ad_format` — `image`, `text`, `video`, `motion`, `network`
* `_ad_video` — an mp4 or webm address, or a YouTube / Vimeo link
* `_ad_poster` — the picture before the video plays
* `_ad_motion` — `drift`, `sweep`, `grain`, `none`
* `_ad_where` — `all`, `front`, `section`, `story`, `page`, `archive`
* `_ad_where_ids` — story, page or section ids, separated by commas
* `_ad_langs` — language codes, separated by commas; empty runs in every language
* `_ad_editions` — edition slugs, separated by commas; empty runs in every edition
* `_ad_priority` — 1 to 10; the higher number wins a place
* `_ad_image`, `_ad_html`, `_ad_url`, `_ad_brand`, `_ad_start`, `_ad_end`,
  `_ad_house`, `_ad_views`, `_ad_clicks`

Option `change_ads`:

* `islands` — the islands are on (`1`) or off (`0`)
* `island_auto` — the plugin puts the page island in the page when the theme
  names no place (`1`)
* `island_exclude` — addresses without an island, separated by commas; the
  default is `/account,/subscribe`
* `motion_speed` — seconds of one round of a moving background
* `languages` — the languages of the desk, `code => name`
* `editions` — the editions of the desk, `slug => name`
* `network`, `adsense_client`, `gpt_network`, `test`, `hide_readers`,
  `ads_txt`, `slots` — as before

== The choice of one page ==

On a story, a page and a section the desk may set the island of the page:

* **Automatic** — the advert that targets the page wins (the default);
* **None** — no island on this page at all;
* **Island #12** — that island shows in the header place of the page only.

The choice is stored as post meta or term meta `_change_ad_island`.

== By language and by edition ==

A paper with many editions sets the lists once at **Stories -> Advertising**:

    ar | Arabic
    en | English
    hu | Hungarian
    …

    dubai | Dubai
    paris | Paris
    budapest | Budapest
    …

An advert then picks any number of languages and any number of editions. No
choice runs everywhere. The two rules stand beside the page rule and the
priority, so one campaign may be "header, stories, Hungarian, Budapest".

Where the language of a view comes from:

1. Polylang (`pll_current_language`) or WPML (`ICL_LANGUAGE_CODE`);
2. `?lang=`, then a path piece that is a language code (`/de/…`);
3. `change_readers_language`, then `change_editorial_language`;
4. the site locale (`en_US` reads as `en-US`, and `en` fits `en-US`).

Where the edition comes from:

1. the edition of change-wire;
2. the `edition` cookie of the edition switch;
3. `?edition=`, then a path piece that is an edition slug.

Both accept a filter: `change_ads_language`, `change_ads_edition`. The lists
accept `change_ads_languages`, `change_ads_editions`.

== The machine calls ==

    GET  /wp-json/change-ads/v1/islands          the adverts and every field
    POST /wp-json/change-ads/v1/islands          create or change one island
    GET  /wp-json/change-ads/v1/languages        the lists and the codes of this view
    POST /wp-json/change-ads/v1/languages        set the lists; "add": true adds to them

    wp change-ads island list
    wp change-ads island add --title="Autumn sale" --place=header --format=video --video=https://example.com/sale.mp4 --link=https://example.com/sale --langs=hu,de --editions=budapest
    wp change-ads island off --id=12
    wp change-ads language list
    wp change-ads language set --langs="hu | Magyar" --editions="dubai | Dubai"

A POST to `/languages` takes the lists as text with one "code | name" on a
line, as an object `{code: name}`, or as a list of codes.

The reader side: a video is muted, in a loop, `playsinline`, `preload="none"`,
and it plays only when it is in view. A reader who asked for less motion keeps
the poster picture. The "Hirdetés" / "Advertisement" label always prints. A
click goes through `?change_ad_click=<id>` and counts.

== Installation ==

1. Copy the folder `change-ads` into `wp-content/plugins/`.
2. Turn the plugin on in the desk.
3. Open **Stories -> Advertising**, choose the network or the test box, save.
4. Add an advert at **Stories -> Advertising -> Own adverts**, and give it a
   form, a place and the pages it runs on.
5. A theme prints a place with `change_ad_place( 'header' )`, or prints
   nothing: with `island_auto` on, the plugin puts the page island in by
   itself.

== Changelog ==

= 0.4.0 =
* Each advert picks languages and editions; empty runs everywhere.
* The desk keeps the two lists; the desk screens, the JSON calls and the
  command line all write them.
* The language of a view comes from Polylang, WPML, the address, the path, the
  language of the paper or the locale, and the edition from change-wire, the
  cookie, the address or the path. Both have a filter.

= 0.3.0 =
* The advertising islands: video, moving background, picture, text or network
  unit in a named place.
* The page rule: all, front, section, story, page, archive, with ids.
* Priority when two adverts want the same place.
* The island choice of one story, page or section: automatic, none, or one
  island.
* A full-page background (`skin`).
* The JSON calls and the command line for an automatic desk.
* One island for one place on one page, and the style and the script load
  without `wp_head`.

= 0.2.0 =
* The own adverts of the desk, the network units, `ads.txt`, the test box.

== License ==

MIT. The code is ours.
