Change SEO
==========

On-site search optimisation for the paper, and the sitemap suite of the desk.
It works with any theme: a theme that calls the WordPress head hook gets the
tags there, and a theme that prints its own page gets them before </head>.

The plugin is open source, MIT, and it needs no paid service.

Version 0.3.0 adds the sitemaps: an index of its own, a file for every post
type and taxonomy, the news file, the film file, the pictures of a story, the
addresses of a box, a feed, IndexNow, a cache and four commands.


What it does
------------

Per story and page:

  search title        a field; empty, the title pattern writes it
  description         a field; empty, the lead, then the first words
  focus keyword       used by the checklist of the editor
  canonical address   only when the story lives elsewhere too
  share picture       the story picture, then the default picture
  schema type         NewsArticle, Article, BlogPosting or WebPage
  noindex             keep the page out of the search engines
  sitemap             keep the page out of the sitemap only
  paid story          the Google News mark of a story behind the wall
  search score        ten checks under the fields

On the front end:

  one title tag
  one meta description
  a canonical link on every page
  a robots line, with noindex on the reader pages and the search page
  Open Graph and Twitter tags (quiet when the theme writes its own)
  NewsArticle or WebPage JSON-LD schema
  a VideoObject JSON-LD entry for the film of a story
  the sitemaps below, and their lines in robots.txt


The sitemaps
------------

  /wp-sitemap.xml              the index: every file below
  /sitemap.xml                 the same index, 301
  /sitemap_index.xml           the same index, 301
  /sitemap-{type}-{n}.xml      one page of a post type
  /sitemap-{taxonomy}-{n}.xml  one page of a taxonomy
  /news-sitemap.xml            the stories of the last two days
  /video-sitemap.xml           the stories that hold a film
  /sitemap-custom-1.xml        the addresses of the box
  /sitemap.rss                 the newest addresses as a feed
  /sitemap.xsl                 the sheet that shows a table in a browser
  /{key}.txt                   the IndexNow key, when that switch is on

A story stays out of every file in four cases:

  the search engines may not see it    the noindex switch
  the editor kept it out               the sitemap switch of the story
  the story has a password             WordPress keeps it out
  the page belongs to a reader         the account and the saved stories

The pictures
------------

An entry names the pictures of the page: the featured picture, the picture of
the desk, the picture of the share card and the pictures in the text. The same
picture is named once, and one address names twenty at most. The switch turns
the pictures off; the tag stays out of the file then.

The news file
-------------

Google keeps two rules and this file follows both: the articles of the last
two days only, and one thousand entries at most. The window can be shorter in
the settings. An entry holds the name and the language of the publication, the
moment the story went up, the title and the tags.

The film file
-------------

The film is the one the schema of the story reads: the shortcode of
change-video, or a bare film link in the text. The entry holds the picture,
the title, the description, the player and the date. A story with no film, or
a film with no picture and no player, stays out.

The length of the film is written too, as seconds. The desk does not read the
film itself: the writer gives the length in the shortcode, duration="10:34" or
duration="PT10M34S", or the desk stores it in the field
_change_video_duration. With no length, the entry leaves it out.

A paid story
------------

Google News asks for a mark on a story that a reader pays for. The schema says
the page is not free, and names the part that sits behind the wall.

  the switch           "Paid story" in the search box of the editor
  the wall             the wall of change-readers marks the story by itself,
                       so the schema always says the same as the page
  the mark             isAccessibleForFree false, and a WebPageElement with
                       the selector .paywall

The mark is about the story, not about the reader who looks at the page now.
A subscriber reads the same page and sees the same mark.

The addresses of the box
------------------------

One address a line. A line may name a date:

  https://example.com/page
  https://example.com/page | 2026-12-01
  https://example.com/page, 2026-12-01

A part of a line with a space in it is not an address and does not go in.

The cache
---------

Each page of a sitemap stays in the cache for twelve hours. A save, a trash,
a term change or a settings save empties it at once, so a new story appears in
the next request. The screen and the command line empty it by hand too.

Priority and change
-------------------

A list has a priority and a change frequency, because the other tools have
them. Google reads neither. It reads the date of the last change.


IndexNow
--------

Bing and Yandex take the address of a new story at once, without a webmaster
tool. The engine needs a key file at the root of the site; the plugin makes
the key, answers the file and sends the address when a story goes live.

  the switch           off at the start; nothing leaves the desk until an
                       editor turns it on
  the key              32 letters of hex, made when the switch turns on
  the message          the host, the key, the key file and the addresses
  the answer           the last ten answers stay on the screen
  the button           the last ten stories and the front page go now
  a local address      never sent: the engine would refuse it

Google needs no message: its ping address has been dead since 2023. Its
crawler reads robots.txt and the index.


Automatic
---------

An uploaded story gets its search data by itself. When a story goes live, the
plugin writes the search title, the description, the focus keyword, the schema
type, the share picture and the picture alt text. A value an editor typed
stays; the plugin fills only the empty fields.

The fill runs on the WordPress save hooks, so it also covers an imported
story, a story from the REST interface, a story from the bulk screen and a
scheduled story at the moment it goes live.

The two switches are on the SEO settings screen:

  fill on publish    the title, the description, the schema, the picture and
                     the alt text
  focus keyword      a tag, then the category, then the words of the title

"Fill the empty fields" on the audit screen runs the same fill on the whole
library, one time, for the stories that were live before the plugin.


The desk
--------

Articles -> SEO settings
  the title pattern ({title}, {paper}, {site}), the site name suffix, the
  default description and picture, the publisher for the schema, the reader
  page switch and extra robots.txt lines. The sitemap has its own screen; this
  one links to it.

Articles -> Sitemaps
  a table of every file: the address, the number of addresses, the number of
  pages and the moment the cache keeps it.
  the switches: sitemap, pictures, news, films, feed, IndexNow.
  the page size (50 to 2000, Google allows 2000 in a file).
  the window of the news (one hour to two days).
  the publication name and the language of the news, and the types of news.
  the addresses of the box.
  a switch, a priority and a change frequency for every list.
  two buttons: empty the cache, and send the new stories to IndexNow.

Articles -> Site audit
  the published stories and pages, and the findings: no description, a long
  description, a long title, no focus keyword, no picture alt text, duplicate
  titles and duplicate descriptions. Each row opens the editor. The screen also
  holds "Fill the empty fields".


Command line
------------

  wp change-seo sitemap status [--all]
  wp change-seo sitemap rebuild
  wp change-seo sitemap urls --kind=news
  wp change-seo sitemap submit

status shows every list, its address, its count, its pages and the moment the
cache keeps it. urls prints the addresses of one list. submit sends the newest
stories to IndexNow and prints the answer.


Plain calls for a theme
-----------------------

A theme needs none of these. Each sits behind function_exists().

  change_seo_sitemap_url()        the address of the index
  change_seo_news_sitemap_url()   the address of the news file
  change_seo_indexnow_state()     on, key, key address, last answer


One owner of the tags
---------------------

When Yoast SEO, Rank Math or All in One SEO is active, this plugin writes
nothing on the front end and answers no sitemap. The settings screen says so.

The sitemap of WordPress core stays off while this plugin runs, so one index
answers and no second set of files answers beside it.


Install
-------

1. Copy the folder into wp-content/plugins/.
2. Turn the plugin on in Plugins.
3. Open Articles -> SEO settings and set the default description and picture.
4. Open Articles -> Sitemaps and turn on the files the paper needs.
5. Open Articles -> Site audit and press "Fill the empty fields".


The data
--------

Post meta: _change_seo_title, _change_seo_desc, _change_seo_keyword,
_change_seo_noindex, _change_seo_canonical, _change_seo_schema,
_change_seo_og_image, _change_seo_sitemap, _change_seo_paid.

Option change_seo (one array).
Option change_seo_active marks the install.
Option change_seo_indexnow_key holds the key of IndexNow.
Option change_seo_indexnow_log holds the last ten answers.
Option change_seo_sitemap_keys lists the pages in the cache.
Option change_seo_sitemap_stamp dates the cache.

Transients: one row for each page of a sitemap, named cs_sm_*.


What is not built
-----------------

  Google Search Console sync   it needs a Google account; the desk keeps none
  hreflang entries             the desk prints one language at a time
  a product sitemap            any public post type already gets a file
  a ping to Google             the address stopped working in 2023


Changes
-------

= 0.3.0 =
  the sitemap suite: an index of its own, a file for every post type and
  taxonomy, the news file, the film file, the pictures of a story, the box of
  addresses, the feed, IndexNow, the cache and the four commands
  the switch that keeps one story out of the sitemap, apart from noindex
  priority and changefreq for every type, with the honest note that Google
  reads neither
  /sitemap.xml and /sitemap_index.xml answer with a 301 to /wp-sitemap.xml
  robots.txt carries the index, the news and the video lines
  the small sheet, so a person can read a sitemap in a browser
  the menu line: Articles, then Sitemaps
  the sitemap of WordPress steps back while this one answers, and answers
  again when the switch is off

= 0.2.0 and before =
  the tags of a page, the fields of a story, the audit, the score, the
  automatic description and the robots file


License
-------

MIT. The code is original; no GPL code of another plugin is copied.
