Plan — every desk call a plain global function
==============================================

Goal: a theme prints only plain names, e.g. change_story_image(). No theme
file holds a name with a backslash in it.


1. The rule
-----------

A call a theme uses is a plain global function with no namespace:
change_*.

A function inside a plugin namespace is a part of the desk. A theme never
calls it. Another plugin may call it, but the public door is the plain one.

Every plain call:
- checks function_exists() before its own name, so two copies never clash.
- keeps the same name for the life of the desk. A new name means a new
  function, and the old one stays.
- gets one line in BLANK-DESK-FEATURES.md section 5.


2. Done: the six calls of the desk fields
-----------------------------------------

  plain call                       does                     namespaced form
  -------------------------------  -----------------------  ----------------------------
  change_story_image( $post )      url, alt, credit,       \ChangeEditorial\image_of
                                   caption
  change_starter_word( kind, key,  the word of one section \ChangeEditorial\starter_word
    language )                     or one page
  change_section_fields( term )    name, slug, url and the \ChangeEditorial\section_meta
                                   six settings of a section
  change_sections()                the sections of the menu, none — the list is
                                   in order                 new
  change_episode_fields( episode ) series, length, sound    none — the keys sit in
                                   file, link, cover        change-episodes
  change_story_fields( $post )     wall, language, review   \ChangeEditorial\stage for
                                   list, lead, stage and    the stage
                                   approval

  - all six sit in change-editorial/inc/api.php.
  - BLANK-DESK-FEATURES.md names the plain calls in sections 4, 5, 11 and 13.
  - Tried on the desk at :8250: all six functions exist. A story with no
    picture gives four empty strings. change_sections() gives the 7 sections
    with their addresses. A bad id, and a slug that does not exist, give an
    empty name and an id of 0, not an error.


3. Done: the audit of every plugin
---------------------------------------

The audit of 2026-12-12 read every change-* plugin and looked for three
things: a theme call with a namespace, a field a theme reads with
get_post_meta(), and a part of the page with no call at all.

  plugin             version  calls  gap found                         fixed with
  -----------------  -------  -----  --------------------------------  -----------
  change-editorial   0.4.4    13     the reads had no call, so the     change_story_reads()
                                     theme read _change_reads by hand
  change-ads         0.4.0     5     none                              -
  change-episodes    0.2.2     3     no list of episodes as data       change_episodes()
  change-readers     0.2.2     8     the theme called                  the wall, the member,
                                     \ChangeReaders\paywall_locked,    the plans and the two
                                     paywall_cut, paywall_box,         addresses
                                     plans() and plan_sells()
  change-seo         0.2.3     2     no api.php at all, so the theme   change_seo_fields()
                                     read _change_seo_* by hand        change_seo_head()
  change-wire        0.1.0     4     none                              -
  change-bulk        0.1.0     0     none: a REST layer, no page part  -
  change-video       0.1.5     5     a new plugin, so it was built      nothing: the five
                                     with plain calls from the start    calls are in
                                                                        inc/api.php
  change-market      0.4.0    11     a new plugin, so it was built      nothing: the eleven
                                     with plain calls from the start    calls are in
                                                                        inc/api.php
  change-series      0.1.0     6     a new plugin, so it was built      nothing: the six
                                     with plain calls from the start    calls are in
                                                                        inc/api.php

The new calls:

  plain call                        does
  --------------------------------  ---------------------------------------
  change_story_reads( $post )       how many times a story was opened
  change_episodes( $limit, series ) the newest episodes as rows
  change_video_player( $url, args ) a film inside the page
  change_video_popup( $url, args )  a film as a card that opens a popup
  change_video_platform( $url )     youtube, vimeo, or an empty string
  change_video_thumb( $url, size )  the picture of a film, '' for Vimeo
  change_video_embed_url( url )     the address of the player
  change_paywall_locked( $post )    true when the wall stands
  change_paywall_cut( $html, post ) the part before the wall
  change_paywall_box( $post )       the box where the story stops
  change_reader_member()            true for a reader with a pass or a plan
  change_plans()                    the plans, with the sells flag
  change_subscribe_url()            the subscription address
  change_account_url()              the account address
  change_seo_fields( $post )        the search fields, filled
  change_seo_head( $robots )        the tags of the page, with the mark
  change_market_ticker( $args )     the price ticker
  change_market_quotes( $symbols )  the cards or the screener table
  change_market_coins( $limit )     the top coins
  change_market_convert( $args )    the currency converter
  change_market_chart( $symbol )    the chart of one symbol
  change_market_screener( $args )   the screener of a market
  change_market_heatmap( $args )    the heatmap of shares or coins
  change_market_calendar( $args )   the economic calendar
  change_market_news( $args )       the market news
  change_market_news_ticker( args ) the newest stories, in a line
  change_market_quote( $symbol )    the numbers of one share, as data
  change_series_fields( $post )     the series, the place, the next part
  change_series_box( $post, args )  the box of the series, printed
  change_series_box_html( post )    the box of the series, as a string
  change_series_nav( $post )        the next and the previous part
  change_series_posts( $series )    the parts of one series
  change_series_list( $args )       every series of the desk

The read counter moved into the desk. change-editorial raises the counter
on one view of a story page, and skips a preview, a feed, a search and a
story that is not public. A theme prints the number only.

The Eclectic theme adapter raised the same key with its own count_read(),
so one view added two. The adapter now calls change_story_reads() in its
three places and keeps no counter. change-editorial is the only writer of
_change_reads.

The head call carries the mark of change-seo, so a theme that prints it in
its own head gets one set of tags, not two.

Tried on the desk at :8250:
  change_seo_fields() gives title, title_tag, description, keyword,
  canonical, image, schema and noindex, filled. "Hello world!" gives the
  title "Hello world!" and the tag "Hello world! — Blank desk".
  change_seo_head() gives 489 characters with one canonical link.
  change_paywall_locked() is true for a reader with no plan, and the cut
  keeps the first 3 paragraphs. change_plans() gives the 3 plans, and the
  first one sells. change_subscribe_url() and change_account_url() give
  the two pages. One view of /hello-world/ raised the reads to 1.


4. The namespaced calls, one by one
-----------------------------------

  function                who calls it now              a theme calls it?
  ----------------------  -----------------------------  -----------------
  image_of                the desk, wrapped              no
  starter_word            the desk, wrapped              no
  section_meta            the desk, wrapped              no
  stage                   the desk, wrapped              no
  read_count              the desk, wrapped              no
  paywall_locked          the desk, wrapped              no
  paywall_cut             the desk, wrapped              no
  paywall_box             the desk, wrapped              no
  paywall_is_subscriber   the desk, wrapped              no
  plans, plan_sells       the desk, wrapped              no
  subscribe_url           the desk, wrapped              no
  account_url             the desk, wrapped              no
  log_add                 change-ads                     no — internal
  is_chief                the desk                       no — internal
  user_sections           the desk                       no — internal
  desk_t                  the desk                       no — internal
  issue_line_text         change-wire                    no — internal

The five internal calls stay inside the desk. They are about the desk's own
work, not about the page.


5. What is left by hand
-----------------------

No key group is left for a theme. Two groups stay in the document as
reference only:

  a. the search fields of change-seo: _change_seo_title, _change_seo_desc,
     _change_seo_keyword, _change_seo_canonical, _change_seo_og_image,
     _change_seo_schema, _change_seo_noindex. They sit behind
     change_seo_fields().
  b. the picture fields: _change_image, _change_image_url,
     _change_image_alt, _change_image_caption, _change_image_credit.
     They sit behind change_story_image().

The advert fields stay out. An advert prints itself. A theme never reads
_ad_*.


6. The check that holds the rule
--------------------------------

  1. In BLANK-DESK-FEATURES.md, this line must print nothing:
       grep -n '\\Change' BLANK-DESK-FEATURES.md
  2. Every plain call in section 5 must exist on the desk:
       wp eval 'foreach ( array( "change_story_reads", "change_episodes",
         "change_paywall_locked", "change_paywall_cut", "change_paywall_box",
         "change_reader_member", "change_plans", "change_subscribe_url",
         "change_account_url", "change_seo_fields", "change_seo_head" ) as $f ) {
         echo $f, ": ", function_exists( $f ) ? "yes" : "NO", "\n"; }'
  3. A theme file must hold no backslash name. The theme reviewer greps the
     theme folder for 'Change[A-Z]'.
  4. A theme file must hold no _pod_ key and no desk key (_change_paywall,
     _change_reads, _change_stage, _change_lead and the rest). The two
     allowed _change_ groups are the search fields and the picture fields of
     section 4.
  5. php -l on each changed file.


7. Order of work
----------------

1. Done: the six wrappers of section 2.
2. Done: the audit of section 3 and the eleven calls it found.
3. When a theme asks for a field that has no call, add the call here, not a
   key list in the document.
4. Each time: php -l, the wp eval check, the doc line, one line in
   WORK-RECORD.txt, and a new version number.

Not in this plan: a change to the saved .sql.gz or a change to the database.
Every call reads, except change_story_reads(): the desk raises that counter
on a view of a story page, never the theme.
