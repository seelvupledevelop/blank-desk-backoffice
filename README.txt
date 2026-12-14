blank backend
=============

This is one plain WordPress, saved with its plugins and its MCP setup.
It carries no paper theme, so any theme fits on top.

  blank.sql.gz             the database
  blank-wp-content.tar.gz  the files, with uploads and plugins
  docker-compose.blank.yml  the stack: MariaDB, WordPress, one helper
  php.ini                  the upload size, so a theme zip fits
  change-bulk/             bulk approve and the language API
  change-editorial/        roles, approval, the review marks, the issue line
                           and the starter content
  change-readers/          subscriptions, paywall, accounts and prices
  change-ads/              the own adverts, AdSense or Ad Manager, ads.txt
  change-episodes/         the episode type, its page, player, list and feed
  change-wire/             the strip line and the editions
  change-seo/              search titles, robots, schema, the audit and
                           the sitemaps
  change-video/            a YouTube or Vimeo film: in the page or in a popup
  change-market/           the markets: ticker, quotes, coins, converter,
                           chart, heatmap, calendar, market news
  change-series/           series and issues: the parts in order, the box,
                           the widget and the page of one series
  change-seo.zip           the same plugin, to upload in Plugins
  change-video.zip         the same plugin, to upload in Plugins
  PLAN-SEO.md              the plan of the automatic search data
  BLANK-DESK-FEATURES.md   what a theme can read and print
  BLANK-DESK-BACKOFFICE.md the admin side, screen by screen
  NEWSPAPER-FEATURES.md    the useful features, and the free GPL tools for
                           the ones the desk does not have
  PLAN-PLAIN-GLOBAL.md     the plan: every desk call a plain global function
  test-start-day.sh        the start-day test of the payments
  test-plan-stop.sh        the cancel, failed-payment and refund test
  install.sh               start it here
  save.sh                  write the saved files from a running desk
  manifest.txt             what was in the saved site

Start it
--------

  ./install.sh desk 8181

It needs Docker. The first argument is a name, the second a free port.
Then:

  site   http://127.0.0.1:8181
  admin  http://127.0.0.1:8181/wp-admin
  rest   http://127.0.0.1:8181/wp-json

The admin password is in manifest.txt, or was given to you with the copy.
Change it before the site leaves your computer.

Inside the site
--------------

  change-bulk          bulk "Publish (approve)" on Posts and Pages
  change-bulk          language API: POST /wp-json/change-bulk/v1/language
  cowboy-mcp           MCP server for an AI agent, at /wp-json/cowboy-mcp/v1/endpoint
  classic-editor       the old post screen
  simple-history       who changed what
  query-monitor        slow queries while you test
  health-check         find the plugin that breaks a page
  enable-media-replace swap a photo in place
  regenerate-thumbnails  rebuild image sizes
  safe-svg             allow SVG files
  wordpress-importer   Tools -> Import

The MCP connection is inert until someone approves a connection or makes
an API key: Settings -> Cowboy MCP -> Connections.

Advertising
-----------

change-ads holds the adverts of the desk. An advert is a post in Adverts
with a place, a picture or a short text, a link and the days it runs. A place
prints only when an advert runs there today, so an empty place never leaves a
frame on the page.

  Posts -> Adverts           the own adverts, their days, views and clicks
  Articles -> Advertising    AdSense or Ad Manager, ads.txt, the places

Google AdSense or Google Ad Manager needs no second plugin: a story place
before the text, after the second paragraph and under the text, and a place
at the foot of the page. A theme that builds its own head still gets the code,
because the plugin prints it in the footer too.

"Test mode, without an account" shows a dashed box in every place, so the
places can be checked before the AdSense account is approved.

The places are the same on every theme, and a theme prints one with one call:

  change_ad_place( 'header' )     header, article_top, article_middle,
  change_ad_place( 'footer' )     article_bottom, footer, skin

  [change_ad place="article_middle"]   the network unit of a place
  [change_advert place="header"]       one own advert

With no call from the theme, the header place and the foot place still print
by themselves, and a story gets its place after the second paragraph.

Episodes
--------

change-episodes keeps the podcast in a plugin, not in a theme. It makes the
"Podcast episodes" screen when no theme has made that type already, with the
series, the length, the sound file, a YouTube or Vimeo link and the cover
behind the player. A theme that carries its own episode type keeps it; the
plugin then adds the list, the widget and the feed.

The episode has a page of its own on any theme, at /podcast/the-name/, with
the player above the text. A theme that prints no player still gets one,
because the plugin puts it above the text of the episode.

  [change_episodes limit="4" title="Műsor"]   a list on any page
  [change_episode_player id="12"]              one player, anywhere
  Epizódok widget                             any sidebar or footer
  /feed/podcast/                              Apple Podcasts and Spotify

  change_episode_player()      the player of the current episode
  change_episodes_list( 4 )    the newest episodes, as a string

Search engines
--------------

change-seo puts the search tags on the page with any theme. A theme that
calls the WordPress head hook gets them there; a theme that prints its own
page gets them before </head>. One title, one description, one canonical
link, one robots line, the share card and the schema of a story. A theme
that writes its own share card keeps it, and the plugin stays quiet.

The plugin steps back when Yoast SEO, Rank Math or All in One SEO is on.

The sitemaps answer from the plugin too, with no line in a theme: the index
at /wp-sitemap.xml, a file for every public post type and taxonomy, the news
file of the last two days, the file of the stories that hold a film, the
pictures of a page, the addresses of a box, a feed and the key file of
IndexNow. The sitemap of WordPress core stands off, so one index answers.

  Articles -> SEO settings   the title pattern, the default description and
                             picture, the publisher, the reader pages and the
                             robots lines; the sitemap has its own screen
  Articles -> Sitemaps       the switches, the page size, the window of the
                             news, the addresses of a box, the priority of a
                             list, the cache and IndexNow
  Articles -> Site audit     the findings of the published stories and pages
  the story editor           the search title, the description, the focus
                             keyword, the canonical, the schema type, the
                             second switch (out of the sitemap) and the score

Install.sh turns change-seo on by itself after the files are in place. On a
site that is already up, turn it on in Plugins.

The search data writes itself. When a story goes live, the plugin fills the
search title, the description, the focus keyword, the schema type, the share
picture and the picture alt text. It never overwrites a value an editor typed.
The same fill covers an imported story and a story that comes through the REST
interface. "Fill the empty fields" on the audit screen runs it once on the
stories that were live before the plugin.

Test the start day
------------------

test-start-day.sh checks the payment start-day rule of the change-readers
plugin with signed webhook events, the way Stripe sends them. It checks that
the plan starts on the day the money arrived, not on the day the message
reached the site, and that a future day becomes now. It also checks that a
repeated event changes nothing, that the first charge is not a renewal, and
that a later invoice counts one renewal and keeps the first day.

Run it from this folder, with the site up:

  ./test-start-day.sh

It needs Docker and python3. It reads the webhook secret from the site and
prints PASS or FAIL for each case. It removes its own test records at the end.
Defaults fit a site on http://127.0.0.1:8200; SITE, WP_VOLUME, DOCKER_NETWORK
and the DB_* variables change them. The header of the script lists them all.

Test the end of a plan
----------------------

test-plan-stop.sh checks that a plan stops when it should, with signed webhook
events. A cancelled subscription and a full refund close the record at once,
so the paywall closes with it. A failed payment keeps the days the money
covered, and the paywall closes at the end of them. A part refund keeps the
plan. A repeated event changes nothing. The script reads the record back, asks
the paywall about the pass, loads a story to see the wall on the page, and puts
the subscription list and the log back the way it found them.

  ./test-plan-stop.sh

The events it needs are customer.subscription.deleted, invoice.payment_failed
and charge.refunded. Pick them on the webhook line of Stripe next to
checkout.session.completed and invoice.paid.

Save it
-------

The desk is saved in this folder, in two files: blank.sql.gz is the database
and blank-wp-content.tar.gz is wp-content with its plugins and uploads. Keep
the two files together: install.sh needs both.

After a plugin or a file changes, save the files from the running desk:

  ./save.sh desk                     write blank-wp-content.tar.gz here
  ./save.sh desk ../backups/blank    write it into another folder

Name first, saved folder second. The desk must run, because the script copies
wp-content out of its container. It leaves out change-bulk, which the stack
mounts again, and it writes a temporary file first, so a failed run keeps the
old saved file. It does not touch blank.sql.gz; dump the database by hand when
the database changed.

The script prints the version of each change-* plugin in the new file beside
the version in this folder. Two different numbers mean the desk still holds an
old plugin. Copy the new files into the desk, then run the script again. This
is how the saved desk kept an old change-seo once, without a warning.

A plugin reaches a fresh desk in one of two ways:

  change-bulk          the stack mounts it from this folder
  every other          it sits in the saved files; install.sh turns on every
  change-* plugin      change-* plugin it finds in the package

The desk and the theme
-----------------------

The desk decides what exists. The theme decides how it looks. Every feature
of the desk has one plain call, so any theme prints it and no theme needs to
carry the logic:

  change_ad_place( 'footer' )     one advert place
  change_episode_player()         the episode player
  change_episodes_list( 4 )       the newest episodes
  change_review_stories()         the review list of the desk
  change_section_lead( $id )      the lead story of a section
  change_front_plan()             the main story, the thumbnails and the
                                  review rail of the front page
  change_paper_issue_text()       Volume I · No. 1
  change_wire_strip()             the whole strip line
  change_wire_line( 'rates' )     one part of the strip
  change_wire_edition()           paris, dubai or budapest
  change_subscribe_page()         the subscription page

Every call is a plain function, so a theme calls it with no knowledge of the
plugin. The functions and the shortcodes are listed in the readme of each
plugin.

The marks and the starter content
---------------------------------

change-editorial holds the marks of the editor. On the story screen, in the
box "Szemle (Review)":

  Put this story in the review list
  Place in the review list     1 comes first, 0 keeps the newest first
  Lead story of its section    the big place of its section page

A theme reads the list with change_review_stories() and the lead story of a
section with change_section_lead().

The front page plan lives on Articles -> Front page plan. A theme prints it
with change_front_plan(), which gives the main story, the thumbnails and the
review rail as posts, so no theme reads the option name. Only a published
story comes back.

Articles -> Desk settings holds the year of the paper and the number of the
issue. A new desk makes its own starter content on the first page view after
the plugin turns on: the 7 sections, the 7 standing pages, the story
addresses and Volume I · No. 1. It adds only what is missing, so a desk with
content keeps its own sections. The button on Desk settings makes the missing
parts again at any time.

The 7 sections and the 7 pages carry the English word as their key, and the
word of every language of the desk under it: Politics / Политика / سياسة /
政治. A new desk takes the words of its own language, so an Arabic desk starts
with Arabic sections. The desk settings sets a custom word for one section or
one page, for one language at a time. The slug stays the English key, so an
address never moves.

The issue line speaks every language
The language list on Desk settings holds 36 languages, each named in its own
words. The desk writes the line in the words of the chosen language:

  Volume I · No. 1            English
  I. évfolyam · 1. szám       Magyar
  Jahrgang I · Nr. 1          Deutsch
  Том I · № 1                 Русский
  المجلد I · العدد 1          العربية
  כרך I · גיליון 1            עברית
  第I卷 · 第1期               中文
  第I巻 · 第1号               日本語

A theme asks for the line and prints it, in the language of the desk or in a
language it names:

  change_paper_issue()            print the line
  change_paper_issue_text()       the line, as a string
  change_paper_issue_text( 'ar' ) the line in Arabic
  change_paper_language()         the language code of the desk
  change_paper_languages()        every language: code => its own name

Empty, the language follows the language of the site. A language outside the
table falls back to English. The filter `change_editorial_languages` adds a
language the table does not hold, or a better word for one paper; the readme
of change-editorial shows the call.

Series and issues
-----------------

change-series holds the series of the paper: an issue, a course, the chapters
of one story. A story joins a series in the Series box of the story screen,
and takes a place in it. The place sets the reading order.

The box prints by itself under a story that is in a series, on any theme:

  PART 3 OF 8 IN THE SERIES THE VANISHING COAST
  1  The coast moves west
  2  The village on the sand
  3  A new map for the coast
  PREVIOUS PART            NEXT PART

The reader sees the place in the list, so the numbers run 1 to the end. The
place 0 puts a story after the numbered parts, by date.

Posts -> Series order holds the order of the parts, one table for each
series: the arrows move a part, and two buttons publish every part or give
every part back to draft. The same screen sets the box: after the story,
before it, or off, in one of four looks (plain, panel, paper, dark).

The page of one series is /series/the-name/, with its cover, its words and
the parts in order. A theme that has no taxonomy-change_series.php gets the
page of the plugin.

The parts on any page:

  [change_series_box]                      the box of the story
  [change_series_nav]                      the next and the previous part
  [change_series_posts series="the-name"]  the parts of one series
  [change_series_list limit="12"]          every series of the desk

A theme prints the same parts with change_series_fields(),
change_series_box(), change_series_nav(), change_series_posts() and
change_series_list().

The widget "Series" shows one series and its parts in any sidebar or footer,
with a title, the series, how many parts and the look. The choice "The series
of the page" takes the series of the story, or of the series page, and prints
nothing on a page with no series.

The box, the widget and the page read in the language of the desk, the same
language as the issue line: German "Teil 2 von 3 der Serie", French "Partie 2
sur 3 de la série", Arabic "الجزء 2 من 3 في السلسلة" and right to left. A
language outside the 36 reads in English; the filter `change_series_words`
gives a paper its own words.


The strip and the editions
--------------------------

change-wire prints the line above the masthead: the date, the name day, the
issue, the weather and the exchange rates. The rates are kept 15 minutes and
the weather 30, so a page view does not wait on a service.

The editions are the reader's choice of the paper: paris, dubai or budapest.
The choice lives in one cookie for a year, and the page carries
is-edition-paris in its body class, so a theme colours the page its own way.

  [change_wire_strip]             the whole line
  [change_wire part="name_day"]   one part
  [change_editions]               the switch

The video
---------

A story can hold a film from YouTube or Vimeo. By default the reader sees the
picture of the film and a play sign, and one click opens the film in a popup.
Add inline="1" and the film plays inside the page instead. No theme file is
needed, and a reader with no JavaScript still reaches the film.

  [change_video url="https://youtu.be/ID" title="The film"]
  [change_video url="https://youtu.be/ID" inline="1"]
  [change_video url="https://youtu.be/ID" inline="1" poster="1"]
  [change_video]https://vimeo.com/81527238[/change_video]

A theme that builds its own block prints change_video_player( $url ) for a
film in the page, or change_video_popup( $url ) for a popup. The other calls
are change_video_platform(), change_video_thumb() and
change_video_embed_url(). The readme of change-video shows them.

The player is asked on youtube-nocookie.com, and Vimeo with dnt=1, so the
reader gets no cookie of the video host before the film starts.

Stop it
-------

  docker compose -p blank-desk down
  docker compose -p blank-desk down -v   # and drop the data
