WordPress Blank Desk — what a theme can use
===========================================

This is one plain WordPress with 13 change-* desk plugins and no paper
theme. The desk holds the news. A theme holds the look only.

Paste a prepared HTML page in front of this list, and we make the theme
from these parts. Each part below is a real function or a real address
of this desk.

Tested on http://127.0.0.1:8272 on 2026-12-13.


1. The rule
-----------

The desk decides what exists and what it says.
The theme decides how it looks.

A theme may print the calls below, or print its own markup from the same
data. A theme must not save content, make a section, change an option or
register a post type.


2. The page map
---------------

address              what the page shows                  theme file
-------------------  -----------------------------------  ---------------
/                    the front page                       front-page.php
/<section>/          one section                          category.php
/<story-slug>/       one story                            single.php
/<page-slug>/        a standing page                      page.php
/subscribe/          the plans and the payment form       page.php
/account/            the reader account, saved stories    page.php
/podcast/            every episode                        archive-podcast.php
/podcast/<episode>/  one episode and its player           single-podcast.php
/series/<slug>/      one series, its parts in order       taxonomy-change_series.php
/author/<name>/      one writer                           author.php
/?s=<word>           search                               search.php
<not found>          the 404 page                         404.php
/wp-sitemap.xml      the sitemap index                    (the plugin)
/sitemap-post-1.xml  one page of the stories              (the plugin)
/news-sitemap.xml    the stories of the last two days     (the plugin)
/video-sitemap.xml   the stories that hold a film         (the plugin)
/sitemap.rss         the newest addresses as a feed       (the plugin)
/sitemap.xsl         the sheet that shows a table         (the plugin)
/robots.txt          the robots file, with the sitemaps   (the plugin)

WordPress picks these files. A theme with only index.php still works.
A section page answers 404 until the section holds one published story.
The Subscribe and Account pages carry a shortcode, so page.php prints
them on any theme.


3. What the desk holds
----------------------

story      a post. Title, text, excerpt, date, writer, picture, section.
section    a category. The starter makes 7: Politics, World, Economy,
           Culture, Opinion, Science, Sport.
page       a page. The starter makes 7 standing pages.
writer     a user with a desk role.
episode    the type podcast.
series     a set of stories in reading order: an issue, a course, the
           chapters of one story. The taxonomy change_series.
advert     the type change_ad. It never shows as a story.
reader     a reader account. No story, no page.
video      a link to a YouTube or Vimeo film in a story. The desk prints
           the card and the popup it opens.
price      the price of a share, a coin or a currency. The desk reads it
           from a public source and keeps it for minutes.

The default category "Uncategorized" is not a section. Never print it.


4. The fields of a story
------------------------

A theme asks for the fields. It does not read the key names by hand.

The picture:

  $image = change_story_image( $post );
  $image['url']      the picture
  $image['alt']      the alt text
  $image['credit']   the photographer
  $image['caption']  the caption

The desk fields: the wall, the language, the review list, the lead, the
stage and the approval:

  $story = change_story_fields( $post );

  $story['paywall']           'locked', 'open' or empty
  $story['locked']            true when the story sits behind the wall
  $story['language']          the language code of the story, when set
  $story['in_review']         true when the story sits in the review list
  $story['review_order']      its place in the review list, 1 is first
  $story['lead']              true when it leads its section page
  $story['stage']             draft, editing, review, approved, returned,
                              scheduled, published, private or trash
  $story['blocked']           the reasons, when the desk stopped the story
  $story['approved_by']       the id of the reviewer, 0 when none
  $story['approved_by_name']  the name of the reviewer
  $story['approved_at']       the day of the approval, as a time stamp
  $story['return_note']       why the reviewer gave it back
  $story['returned_at']       the day it went back, as a time stamp

The number of reads. The desk counts one view of a story page, so a theme
prints the number and never counts. One view adds one; a theme keeps no
counter of its own.

  change_story_reads( $post )   how many times the story was opened

The wall of a story. A theme with the line
add_theme_support( 'change_readers_paywall' ) draws it with three calls:

  change_paywall_locked( $post )       true when the wall stands
  change_paywall_cut( $html, $post )   the part before the wall, or the
                                       whole text when the story is open
  change_paywall_box( $post )          the box where the story stops

The reader and the plans:

  change_reader_member()   true when the reader holds a pass or a plan
  change_plans()           the plans: key, name, price, when, lines,
                           archive and sells
  change_subscribe_url()   the address of the subscription page
  change_account_url()     the address of the reader account

The search fields come from one call, filled the way the desk fills them:

  $seo = change_seo_fields( $post );

  $seo['title']        the search title: the typed one, or the title
  $seo['title_tag']    the whole title: the typed one, or the pattern
  $seo['description']  the typed one, then the lead, then the first words
  $seo['keyword']      the focus keyword
  $seo['canonical']    the typed address, or the address of the story
  $seo['image']        the typed picture, the story picture, then the
                       default picture
  $seo['schema']       NewsArticle, Article, BlogPosting or WebPage
  $seo['noindex']      true when the story must stay out of search
  $seo['paid']         true when a part of the story sits behind the wall

A theme with its own head prints the tags of the page with one call:

  change_seo_head()                 the description, the canonical link,
                                    the robots line, the share card and
                                    the schema, as a string
  change_seo_head( false, false )   the same, without the robots line and
                                    the share card

Two key groups stay under the calls as reference only. A theme never
reads them by hand:

  _change_seo_title, _change_seo_desc, _change_seo_keyword,
  _change_seo_canonical, _change_seo_og_image, _change_seo_schema,
  _change_seo_noindex, _change_seo_sitemap, _change_seo_paid
  _change_image, _change_image_url, _change_image_alt,
  _change_image_caption, _change_image_credit

A theme prints the picture, the lead text (the excerpt) and the section
name.

The fields of a section come from one call. Do not read the term meta by
hand:

  $section = change_section_fields( $term );

The call takes a term, a term id or a slug, e.g. 'politics'. It gives:

  $section['id']           the section id
  $section['name']         its name, in the language of the desk
  $section['slug']         its address word, e.g. politics
  $section['url']          its address
  $section['intro']        the intro line of the section page
  $section['colour']       the colour of the section
  $section['order']        its place in the menu
  $section['in_menu']      true when it shows in the menu
  $section['lead']         the id of the lead story, 0 when none
  $section['in_szemle']    true when the review list takes its stories

The whole menu is one more call:

  foreach ( change_sections() as $section ) { ... }

It gives the same keys, in menu order. The default category and a section
taken out of the menu stay out.

The fields of an episode come from one call:

  $episode = change_episode_fields( $episode );

  $episode['series']        the series name
  $episode['duration']      the length, as text
  $episode['audio']         the sound file address
  $episode['link']          a YouTube or Vimeo address
  $episode['cover_behind']  true when the cover sits behind the player

The fields of an advert (type change_ad):

  _ad_position             the place
  _ad_brand                the brand line
  _ad_image                the picture
  _ad_html                 a short text or own HTML
  _ad_url                  the link
  _ad_start, _ad_end       the days it runs
  _ad_where, _ad_where_ids the pages it runs on
  _ad_langs, _ad_editions  the languages and editions it runs in
  _ad_format               picture, text, video, motion or network
  _ad_video, _ad_poster    the film and its poster
  _ad_motion               the moving background
  _ad_priority             which advert wins a place
  _ad_house                "1" for an advert of the paper itself
  _ad_views, _ad_clicks    the numbers

An advert prints itself. A theme never prints _ad_* by hand.


5. The calls, plugin by plugin
------------------------------

This is the audit of the desk. Every call is a plain global name: no
backslash in it and no namespace. Every call sits behind
function_exists(), so a site with the plugin off has no error.

Every call a theme may use is plain. No theme call needs a namespaced
name, and no theme call needs a meta key read by hand. The two key
groups of section 4 are reference only.

Print with echo; the _html and _text calls give a string.

change-editorial 0.4.5

  call                                  what it gives
  ------------------------------------  --------------------------------
  change_paper_issue()                  Volume I · No. 1
  change_paper_issue_text( $lang = '' ) the same line, as a string
  change_paper_language()               the language code of the desk
  change_paper_languages()              code => name, 36 languages
  change_review_stories( $limit = 4 )   the review list, as posts
  change_section_lead( $term_id )       the lead post of a section
  change_front_plan()                   the front page plan: main (post or
                                        null), thumbs and szemle, as posts
  change_section_fields( $section )     the name, url and six settings of a
                                        section
  change_sections()                     the sections of the menu, in order
  change_story_fields( $post )          the wall, language, review list,
                                        lead, stage and approval of a story
  change_story_reads( $post )           the number of reads of a story
  change_story_image( $post )           the picture of a story: url, alt,
                                        credit, caption
  change_starter_word( $kind, $key, $language )
                                        the word of a section or a page
  change_episode_fields( $episode )     the series, length, sound file,
                                        video address and cover of an episode
  change_page_url( $url_or_parts )      page URL with #Theme-... settings hash;
                                        array builds desk/language/section/slug
  change_settings_hash()                the current settings hash
  change_settings_state()               theme, mix, other locations, weather

change-ads 0.4.0

  change_ad_place( $place )             one advert place
  change_ad_place_html( $place )        the same place, as a string
  change_ad_island( $place )            one advertising island
  change_ad_island_html( $place )       the same island, as a string
  change_ad_island_choice( $id, $kind ) the island chosen for a page

change-episodes 0.2.2

  change_episode_player( $episode )     the player of one episode
  change_episodes( $limit, $series )    the newest episodes, as data
  change_episodes_list( $limit, $series, $title )
                                        the newest episodes, as a string

change-market 0.4.0

  change_market_ticker( $args )        the price ticker
  change_market_quotes( $symbols )     the quote cards or a screener table
  change_market_coins( $limit )        the top coins, as a table
  change_market_convert( $args )       the currency converter
  change_market_chart( $symbol )       the chart of one symbol
  change_market_screener( $args )      the screener of a market
  change_market_heatmap( $args )       the heatmap of shares or coins
  change_market_calendar( $args )      the economic calendar
  change_market_news( $args )          the market news
  change_market_news_ticker( $args )   the newest stories, in a line
  change_market_quote( $symbol )       the numbers of one share, as data

  Three public sources, and no key: Nasdaq for the American shares,
  CoinGecko for the coins and the European Central Bank through
  frankfurter.dev for the rates. The chart, the screener, the heatmap,
  the calendar and the market news come from TradingView. The prices are
  indicative and may be delayed, and they are not advice.

  A share price and a coin price stay three minutes in a transient, a
  rate half an hour, and an old answer stays for six hours, so a slow or
  a closed source never stops the page. The arguments: kind, label, move,
  speed, layout, limit, amount, from, to, symbol, market, height, section.

  Nasdaq knows the American market only. A free key adds a share of
  another exchange, an index and a commodity: Twelve Data, Alpha Vantage
  or EODHD, on the Markets screen. The key comes from wp-config.php as
  CHANGE_MARKET_KEY, or from the environment with the same name, and
  never from the database: a saved database travels in the package. A
  key of 0.2.0 still in the database is read, and the screen shows a
  warning and a button that removes it. The desk asks the keyed source
  first and falls back to Nasdaq for an American share. "Save and check"
  shows the price of the first symbol or the word of the source.

  Every part takes design="plain", "panel", "paper" or "dark". The
  markup and the words stay the same, so the same part fits a light page,
  a box or a printed look. The Markets screen has a builder: choose the
  part, the look, the symbols and the count, and it shows the shortcode
  with a live preview and a copy button. The writer pastes the shortcode
  into the Shortcode block of any page or story, on any theme.

change-series 0.1.0

  change_series_fields( $post )         the series, the place, the next part
  change_series_box( $post, $args )     the box, printed
  change_series_box_html( $post, $args )
                                        the box, as a string
  change_series_nav( $post )            the next and the previous part
  change_series_posts( 'the-name' )     the parts of one series
  change_series_list( $args )           every series of the desk

  A series is a taxonomy of the stories, and a story has a place in its
  series. The place sets the reading order; the reader sees the place in the
  list, so the numbers run 1 to the end. The box prints by itself under the
  story on any theme: the line "Part 3 of 8", the parts and the next part.
  The screen sets the place of the box: after the story, before it, or off.

  The Posts screen carries a Series column and a filter, so an editor finds
  the stories of one series. The page of one series, /series/the-name/, comes
  from the plugin when the theme has no taxonomy-change_series.php.

  The widget "Series" shows one series and its parts in any sidebar or footer
  of any theme. It takes a title, the series (or "The series of the page"),
  how many parts and the look. A page with no series prints no widget.

  The box, the widget and the page read in the language of the desk, the same
  language as the issue line: German "Teil 2 von 3 der Serie", French
  "Partie 2 sur 3 de la série", Arabic "الجزء 2 من 3 في السلسلة". Arabic,
  Persian and Hebrew read right to left, and the page carries dir="rtl". A
  language outside the 36 reads in English. The filter `change_series_words`
  gives a paper its own words.

  The fields of one story:

  $series = change_series_fields( $post );

  $series['has']          true when the story is in a series
  $series['id']           the series id
  $series['name']         its name
  $series['slug']         its address word
  $series['url']          its address
  $series['description']  its words
  $series['cover']        its picture
  $series['part']         the place of the story, 1 is first
  $series['count']        how many parts the series holds
  $series['prev']         id, title, url and part of the part before
  $series['next']         the same for the part after

  A story with no series gives has false and empty fields. The arguments of
  the box: design, show_list, show_nav, limit.

change-readers 0.2.2

  change_subscribe_page()               the plans and the form, as a string
  change_paywall_locked( $post )        true when the wall stands
  change_paywall_cut( $html, $post )    the part before the wall
  change_paywall_box( $post )           the box where the story stops
  change_reader_member()                true for a reader with a pass
  change_plans()                        the plans, with sells
  change_subscribe_url()                the subscription address
  change_account_url()                  the account address

change-seo 0.3.0

  change_seo_fields( $post )            the search fields of a story
  change_seo_head( $robots, $social )   the tags of the page, as a string
  change_seo_sitemap_url()              the address of the sitemap index
  change_seo_news_sitemap_url()         the address of the news sitemap
  change_seo_indexnow_state()           on, key, key address, last answer

  A paid story carries the mark of Google News. The switch "Paid story" on
  the story turns it on, and the wall of change-readers turns it on by
  itself, so the schema says the same as the page. The schema holds
  isAccessibleForFree false and a WebPageElement that names the selector
  .paywall, the wall the readers plugin prints. A subscriber reads the same
  page and sees the same mark.

  The sitemaps answer from the plugin, so a theme prints nothing for them.
  One index stands at /wp-sitemap.xml, and /sitemap.xml answers 301 to it.
  Behind it: a file for every public post type and every public taxonomy,
  the news file of the last two days, the file of the stories that hold a
  film, the pictures of a page, the addresses of a box, a feed and the key
  file of IndexNow. A story stays out when the search engines may not see
  it, when the editor keeps it out, when it has a password, or when the
  page belongs to a reader. The sitemap of WordPress core stands down, so
  one index answers. The cache of a page lasts twelve hours and a save
  empties it. Articles -> Sitemaps holds the switches, the addresses of
  the box, the priority of a list and the button of IndexNow. Four
  commands sit under wp change-seo sitemap.

  The film of a story goes to the page data as a VideoObject, so a search
  engine can show the film with the story. The plugin reads the film link
  from the shortcode of change-video, or from a bare film link in the text
  of the story, so change-video may be off. The entry holds the name, the
  description, the picture, the moment the story went up, the player
  address and the page. The picture is the film picture; a Vimeo film
  takes the story picture. A story with no film gets no film entry, and a
  story kept out of the index gets none of the two.

change-video 0.1.5

  change_video_player( $url, $args )   a film inside the page
  change_video_popup( $url, $args )    a film as a card that opens a popup
  change_video_platform( $url )        youtube, vimeo, or an empty string
  change_video_thumb( $url, $size )    the picture of a film, '' for Vimeo
  change_video_embed_url( $url, $auto )
                                       the address of the player

  The arguments: title, thumb, alt, text, class, size, poster, autoplay.
  A film with no picture prints a text link. poster shows the picture
  first and starts the film on a click, in the same place. The player is
  asked on youtube-nocookie.com, and Vimeo with dnt=1. The picture is the
  large one when the film has one, and the medium one when it has not.

  The popup keeps the keys. The close button comes first, so the key Tab
  goes from it into the film; Shift and Tab come back, and the key Esc
  closes from the close button. A click on the dark place closes too.

change-wire 0.1.0

  change_wire_strip()                   the whole strip line, as a string
  change_wire_line( $part )             date, name_day, issue, weather, rates
  change_wire_edition()                 paris, dubai or budapest
  change_wire_editions()                the switch, as HTML

change-blocks 0.7.0

  call                                  what it gives
  ------------------------------------  --------------------------------
  change_blocks( $name, $args )         one block, as a string, by name
  change_blocks_render( $name, $args )  the same call, with the long name
  change_blocks_ticker( $args )         the headlines, one rolling line
  change_blocks_headlines( $args )      the headlines, one line each, still
  change_blocks_cards( $args )          a row of compact cards
  change_blocks_carousel( $args )       the carousel of stories
  change_blocks_headliner( $args )      a narrow list with a flag
  change_blocks_grid( $args )           the grid of stories
  change_blocks_section_head( $args )   a heading and its one link
  change_blocks_quote( $text, $args )   a pull quote
  change_blocks_text( $text, $args )    one line of large text
  change_blocks_ad( $place, $args )     the ad plate of one place
  change_blocks_market_ticker( $args )  the price tape, from change-market
  change_blocks_market_quotes( $symbols, $args )
                                        the quote cards or a screener line
  change_blocks_look()                  the default look of the desk
  change_blocks_place( $name, $where )  put a tape in a place: inside, top,
                                        side-left, side-right or off

  The names of change_blocks(): ticker, headlines, cards, carousel,
  headliner, grid, section-head, quote, text, ad, market-ticker and
  market-quotes. The call also takes the long name, e.g.
  change/blocks-grid.

  The looks: traditional, light, dark. A call with no look takes the look
  of the desk. Articles -> Layout blocks sets the look, and switches a
  block off; a block that is off prints nothing, from any call.

  The arguments: count, offset, source, order, look, fade, time, speed,
  kicker, excerpt, picture, columns, feature, mode, label, title,
  linkText, linkUrl, effect, text, cite, place, brand, body, cta, mark,
  kind, symbols, layout. A shortcode writes link and link_url for
  linkText and linkUrl; a theme call writes the block names.

  The market calls need change-market. With that plugin off the block
  keeps its place and prints one plain line, "change-market is not
  active." The ad plate takes a place of change-ads; with no place, or
  no advert in it, the plate of the paper shows.

  A page with a block loads the stylesheet and the script of the plugin.
  A theme that prints one of the calls above needs no other line.

change-bulk 0.1.0

  no theme call. It gives each post a language tag in the REST API. A
  theme reads the language code with change_story_fields().

The places: header, article_top, article_middle, article_bottom, footer,
skin. The skin is one full page behind the content.

The markup of each call carries these classes, so a design can style
them:

  .change-strip, .change-strip__item--date, --name_day, --issue,
  --weather, --rates
  .change-series, --plain, --panel, --paper, --dark
  .change-series__line, __title, __list, __item, __num, __name, .is-current
  .change-series-nav, __prev, __next, __word, __title
  .change-series-index, --plain, --panel, --paper, --dark
  .change-series-index__grid, __title, __empty
  .change-series-card, __cover, __body, __name, __count, __lead, __go
  .change-series-page, __head, __cover, __kicker, __title, __lead, __count,
  __list, __item, __num, __body, __name, __date, __foot
  .change-island, .change-advert, .change-advert__img, __body, __brand
  .change-episodes, .change-episode, .change-episode__cover, __body,
  __name, __meta, __lead, __audio, __watch
  .readers-page, .readers-plan, .readers-plan__name, __price, __when,
  __lines, .readers-form
  .paywall, .paywall__tag, __title, __lead, __go, __button, __signin
  .change-video, .change-video__open, __frame, __img, __play, __text,
  .change-video__popup, __box, __player, __close
  .change-ticker, .change-ticker__window, __track, __group, __item, __sym,
  __price, __change, __time, __headline
  .change-market--plain, --panel, --paper, --dark
  .change-market__label, __title, __note
  .change-quotes__grid, .change-quote, __name, __sym, __price, __cur,
  __change, .change-quotes__table, .change-coins__table, __move
  .change-convert, __row, __field, __amount, __from, __to, __swap, __out,
  __value, __code, __note
  .change-embed, .change-embed--chart, --screener, --heatmap, --calendar,
  --news

The review list and the section lead come back as posts, so a theme
loops them and prints its own cards. change_episodes() comes back as
rows, so a theme builds its own episode cards the same way.


6. The shortcodes
-----------------

  [change_ad place="article_middle"]   the network unit of a place
  [change_advert place="header"]       one own advert
  [change_episodes limit="4" title="Podcast"]
  [change_episode_player id="12"]
  [change_wire_strip]                  the whole line
  [change_wire part="rates"]           one part
  [change_editions]                    the edition switch
  [change_subscribe]                   the plans and the form
  [change_readers_account]             the reader account
  [change_video url="https://youtu.be/ID" title="The film"]
                                       a film that opens in a popup
  [change_video url="https://youtu.be/ID" inline="1"]
                                       a film inside the page
  [change_video url="https://youtu.be/ID" inline="1" poster="1"]
                                       the picture first, then the film in
                                       the same place
  [change_video]https://vimeo.com/81527238[/change_video]
                                       the same, with the link between the
                                       tags
  [change_ticker]                      the moving tape of the markets
  [change_ticker kind="crypto" move="0"]
                                       a still line of the coins
  [change_quotes symbols="AAPL,MSFT"]  the quote cards
  [change_quotes symbols="AAPL,MSFT" layout="table"]
                                       a screener line
  [change_coins limit="10"]            the top coins
  [change_convert amount="100" from="EUR" to="USD"]
                                       the currency converter
  [change_chart symbol="NASDAQ:AAPL"]  the chart of one symbol
  [change_screener market="stocks"]    the screener of a market
  [change_heatmap market="crypto"]     the heatmap of the coins
  [change_calendar]                    the economic calendar
  [change_market_news]                 the market news
  [change_news_ticker limit="6"]       the newest stories of the paper,
                                       in a moving line
  [change_series_box]                  the box of the series of the story
  [change_series_box design="paper"]   the box in a printed look
  [change_series_box show_list="0"]    the line and the next part only
  [change_series_nav]                  the next and the previous part
  [change_series_posts series="the-name"]
                                       the parts of one series
  [change_series_list limit="12"]      every series of the desk

The parts of change-blocks. They come in three looks, not four designs:

  [change_tape count="5" speed="slow"]
                                       the news tape, one rolling line
  [change_headlines count="4"]         the headlines, one line each, still
  [change_cards count="3" picture="1"] a row of compact cards
  [change_carousel mode="arrows"]      the carousel of stories
  [change_headliner count="4" label="Urgent"]
                                       a narrow list with a flag
  [change_grid count="8" columns="3"]  the grid of stories
  [change_section_head title="Economy" link="Latest"
   link_url="/category/economy"]       a heading and its one link
  [change_quote cite="A name"]The words[/change_quote]
                                       a pull quote
  [change_text effect="gradient"]The words[/change_text]
                                       one line of large text
  [change_market_ticker kind="stocks" label="Markets"]
                                       the price tape, from change-market
  [change_market_quotes symbols="AAPL,MSFT" layout="cards"]
                                       the quote cards or a screener line

  Every market part above takes design="plain", "panel", "paper" or
  "dark". The Markets screen prints the code with a copy button, so a
  writer pastes a part into any page or story.

  A part of change-blocks takes look="traditional", "light" or "dark"
  instead. The story parts take count, offset, source, order, time,
  speed, kicker, excerpt, picture, columns, feature, mode, label and
  symbols. The quote and the text take their words between the tags, or
  text="", with effect="gradient", "shine", "both", "off" or "plain".
  The quote, the text and the ad plate also take fade="1".

  The ad plate is [change_ad place="article_middle"] too, so the two
  plugins hold the same name. change-blocks adds its name later, so
  while it is on, [change_ad] prints the ad plate of change-blocks and
  not the network unit of the place. The network unit answers again
  when change-blocks is off. [change_advert] stays the advert of the
  paper.


7. What prints with no call from the theme
------------------------------------------

These work on any theme, with no code:

  the search tags      one title, one description, one canonical,
                       one robots line, the og and twitter card, the
                       schema, the sitemaps (index, post types, sections,
                       news, films, pictures, feed) and their robots lines
  the paywall          the cut of the text and the wall, on a story
  the save button      on a story, for a reader who signed in
  the adverts          header over the content, after the second
                       paragraph, under the text, foot of the page
  the episode player   above the text of an episode
  the series box       under the story of a series, on any theme (or before
                       the story, or off, on Posts -> Series and print)
  the series page      /series/the-name/, when the theme has no
                       taxonomy-change_series.php
  the video card       a story with [change_video] prints the card and the
                       popup, or the film inside the page, on any theme
  the edition class    is-edition-paris in the body class
  ads.txt              on /ads.txt
  the podcast feed     on /feed/podcast/

A theme that prints a place itself must not print it twice. The plugin
prints a place once for each page.

A theme that prints its own head writes change_seo_head() in it. The
string carries the mark of the plugin, so the plugin adds no second set
of tags. A theme that draws its own wall prints the three paywall calls
of section 4.


8. The two theme support lines
-----------------------------

  add_theme_support( 'change_readers_paywall' );
      the theme draws the wall itself. Without the line, the plugin
      draws it.

  add_theme_support( 'change_readers_subscribe' );
      the theme has its own designed subscribe page. Without the line,
      the Subscribe page prints the shortcode.

A theme has no other switch. Every other feature is a call.


9. The two bands
----------------

A theme may fire these actions where it wants the band:

  do_action( 'change_wire_band' );       the strip line
  do_action( 'change_episodes_band' );   the podcast band

Or it prints change_wire_strip() and change_episodes_list() in place.


10. Empty states
----------------

A new desk holds 7 sections with no stories, 7 empty pages, one demo
post and no episode. A theme must show:

  no story in a section     a line: "No story in this section yet."
  no episode                a line: "No episode yet."
  no advert in a place      nothing, with no frame
  no reader signed in       the sign-in form, not an error
  no plan price             the plan list, with the "not for sale" line

The desk prints its own lines for the last two.


11. From a prepared HTML page to a theme
----------------------------------------

  1. Put the HTML in one folder. Find the blocks: masthead, menu, lead
     story, story list, section head, story body, podcast band, footer.
  2. Name one WordPress file for each page in the map of section 2.
  3. Copy the head, the masthead and the footer into header.php and
     footer.php. Keep the class names of the design. Build the menu from
     change_sections().
  4. front-page.php: the lead story is the newest post or the review
     lead; the list is the loop. Print the strip with
     change_wire_strip() where the design has the strip.
  5. category.php: the section from change_section_fields() (name, intro,
     colour), the lead (change_section_lead, or the 'lead' field) and the
     loop.
  6. single.php: the title, the date, the writer, the picture
     (change_story_image), the text, the section name, the reads
     (change_story_reads). For the head take change_seo_fields(). A
     theme that draws the wall takes change_paywall_locked(),
     change_paywall_cut() and change_paywall_box().
  7. page.php: the title and the content. The shortcodes of section 6
     work inside the content.
  8. archive-podcast.php and single-podcast.php: the list and the
     player. The player prints by itself too. The fields of an episode
     come from change_episode_fields(). For your own cards take the rows
     from change_episodes().
  9. The series box prints by itself under a story of a series. A theme
     that builds its own box prints change_series_box(). The page of one
     series needs no theme file.
  10. Put change_ad_place( 'header' ), change_ad_place( 'footer' ) and
      change_ad_place( 'skin' ) where the design has those places. Leave
      out the ones the design has no room for.
  11. Add the CSS of the design. Do not add a font or a script from
      another host.

A film in a story prints itself, so the design needs no step for it. A
theme that builds its own video block prints change_video_player() for a
film in the page, or change_video_popup() for a popup, and styles the
.change-video and .change-video-inline classes.

The desk gives every page the body class is-edition-<slug>, so one
design can colour three editions.


12. The checklist of a new theme
--------------------------------

  the front page, a section, a story, a page, /podcast/, /subscribe/
  and /account/ all answer 200
  one title, one description, one canonical link and one set of og:
  tags in the source
  the strip prints once, with the issue line of the desk language
  an advert prints once in its place, and an empty place leaves no frame
  the story page cuts the text at the wall for a reader with no plan
  the episode plays on its page
  a film in a story prints one card, and one click opens the popup
  a story of a series prints one series box with its parts and its next part
  /series/<slug>/ shows the parts in reading order
  no PHP notice in wp-content/debug.log
  the theme reads its story, section, episode and search fields with the
  change_* calls, not with meta keys
  a theme that draws the wall reads it with the three paywall calls
  the theme keeps no read counter: change_story_reads() prints the number
  the theme has no register_post_type, no add_meta_box, no update_option
  and no setcookie
  the site still works with every change-* plugin off


13. The words and the language
------------------------------

The desk language is one setting: Desk settings -> Language (36
languages). It changes the issue line and the starter names.

  change_paper_issue_text()          the line in the desk language
  change_paper_issue_text( 'ar' )    the line in Arabic
  change_paper_language()            en, hu, ar, ru, zh ...
  change_starter_word( 'section', 'politics' )
                                     the word of one section, e.g. Politics
  change_starter_word( 'page', 'contact', 'ar' )
                                     the word of one page, in Arabic

The 7 sections and 7 pages carry a word in every language. The desk
takes the word of its own language. Desk settings sets a custom word
for one section or one page, one language at a time.

The series box, the series widget and the page of one series read in the
desk language too, so a paper in German or Arabic shows its own words.

A theme prints its own small words in the language of the site, or asks
the desk for the issue line. Do not write a second language table.

A theme reads the picture with change_story_image() and the section word
with change_starter_word(). No theme calls a name with a backslash in it.


14. Global features — social media collector
--------------------------------------------

Global feature 003. It comes with the newsroom worker, not a theme call.
Every desk and language can use it. It is not a WordPress plugin: the
collector is Python and WordPress holds the source registry, approvals
and review queue.

  feature              social media collector
  status               phase 1 built; fixture dry-run only
  code                 newsroom/social.py, newsroom/leads.py
  Hermes skill         hermes/skills/eclectic-social-desk/SKILL.md
  command              ./scripts/newsroom collect-social --desk <desk> --dry-run --stage --json
  methods              facebook_page, instagram_business, instagram_hashtag,
                       x_recent_search (official APIs only; TikTok later)
  source rows          122 in config/sources.local.json; all disabled,
                       unapproved and reuse.text = not_approved
  feature record       ECLECTIC EDITION/FEATURES/FEATURE-003-social-media-collector.md

Rules:
- Official APIs only. Do not scrape Facebook, Instagram, X or TikTok pages.
- No private profiles, groups or messages.
- Credentials stay in .env.newsroom, never in WordPress.
- One post is never enough. A second source is required.
- No auto-publish. A human approves every social lead.
- No theme prints a social call in phase 1.
