WordPress Blank Desk — Backoffice
=================================

The back office is the admin side of the desk: http://127.0.0.1:8250/wp-admin

It holds the news work of a newspaper: stories, sections, pages, the
podcast, adverts, readers and the issue. It holds no design. The theme
draws the site; this side writes it.

Sign in with deskadmin / change-local-desk. Change the password before
the site leaves the computer.


1. The building blocks
----------------------

  a story    a post. A writer types it; an editor approves it.
  a section  a category. A story sits in one section.
  a page     a standing page: masthead, contact, privacy ...
  an episode a podcast episode.
  an advert  a paid box in a place on the page.
  a reader   a subscriber or a free reader with an account.

A new desk already holds 7 sections, 7 standing pages, the Subscribe and
Account pages, Volume I · No. 1 and the story addresses. The desk made
them on the first page view. Articles -> Desk settings has a button that
makes any missing part again.


2. The roles
------------

  role               what it may do
  -----------------  -----------------------------------------------
  Writer             write a story, send it to review
  Section editor     approve a story of its own sections
  Chief editor       approve any story, the front page plan, the team
  Photo editor       the pictures, the media library
  Podcast producer   the episodes
  Ad manager         the adverts

The administrator does everything. The desk gives the roles their own
screens; a writer never sees another writer's story in review.


3. The work of one story
------------------------

  1. The writer opens Posts -> Add story. Title, lead (the excerpt),
     text, picture, section. Save as draft.
  2. The writer sends it to review. It moves to Posts -> Waiting for
     review. The writing stops here for this person.
  3. A section editor reads it. Two buttons:
       Approve      the story goes live
       Give back    the story returns with a written note
  4. The chief editor may plan the front page: Posts -> Front page plan.
  5. The story is live. The address is /the-name-of-the-story/.
  6. Posts -> Log shows who approved what, and when.

The review marks sit on the story screen, in the box "Review":
  put the story in the review list
  its place in the list, 1 is first
  lead story of its section

The front page plan reads the same marks. A theme asks for the list.


4. The menus
------------

Posts (the stories)
  All stories            every story, its writer, its section, its state
  Add story              the story screen
  Adverts                the own adverts of the desk
  Waiting for review     the queue of the editors
  Front page plan        which story leads the front page
  Sections               the 7 sections, their colour, order, intro
  Paper pages            the standing pages and their state
  Team                   the people, their role, their sections
  Log                    who did what
  Subscriptions          the readers, their plan, the start and the end
  Paywall                the wall: the free paragraphs, the archive days
  Prices and payment     the three plans, the prices, the Stripe keys
  Reader settings        the account page, the saved stories
  Desk settings          the paper name, the language, the issue line,
                         the starter words, the starter button
  Advertising            AdSense or Ad Manager, the places, ads.txt, a
                         test box with no account
  SEO settings           the title pattern, the description, the picture
  Site audit             the search findings of the whole library

Podcast episodes (own menu)
  the episode list, the series, the length, the sound, the film

Pages
  the standing pages, the Subscribe and Account pages

Media
  the pictures of the stories

Appearance -> Themes
  upload one theme zip. The theme is only a look.

Plugins
  the 7 desk plugins, all active

Users
  the people and their desk role


5. The screens of the reader side
---------------------------------

Prices and payment
  Three plans: Digital, Premium, Annual. A price, a period, the lines
  under the price, the Stripe keys, a test or live switch. A test mode
  shows the form without a charge.

Paywall
  How many paragraphs a guest reads. How many days the archive holds.
  The words of the wall.

Subscriptions
  Every reader who asked: the address, the plan, the state, the day it
  started, the day it ends, the reason it ended. Approve, end or delete
  a row by hand. The bulk actions tick many rows at once.

Reader settings
  The account page, the saved stories, the sign-in words.

The flows behind these screens were tested with Stripe test events:
the plan starts on the day the money arrived, a cancelled subscription
closes at once, a failed payment keeps the days the money covered.


6. The screens of the page
--------------------------

Advertising
  A network unit needs an AdSense or Ad Manager id. Without an account,
  the test box shows a dashed frame in every place, so the design can be
  checked. The places: header, article_top, article_middle,
  article_bottom, footer, skin.

Adverts (under Posts)
  One own advert: a picture, a text, a film, a moving background or a
  network unit. Its place, its pages, its days, its languages, its
  edition, its priority. Views and clicks count. An advert of the paper
  itself carries no price.

Desk settings
  Paper name, language (36 languages), Volume and issue, the words of
  the 7 sections and 7 pages for one language at a time, and the
  starter button.

SEO settings and Site audit
  The title pattern, the default description and picture, the publisher,
  the sitemap, the robots lines. The audit lists the findings of the
  published stories. "Fill the empty fields" writes the search data of
  the old stories once. A typed value is never overwritten.


7. The first ten minutes of a new desk
--------------------------------------

  1. Posts -> Desk settings: the paper name, the language, Volume and
     issue. Check the issue line in the preview.
  2. The same screen: a custom word for a section or a page, if the
     paper uses its own words.
  3. Posts -> Sections: the order and the colour of the sections.
  4. Posts -> Team: make the writers and the editors.
  5. Appearance -> Themes: upload one theme zip, then activate it.
  6. Posts -> Add story: one story, approve it, open the front page.
  7. Advertising: the places, then a test box.
  8. Prices and payment: the plan prices. Add the Stripe keys when the
     paper is ready to sell.
  9. SEO settings: the publisher, the default picture.
 10. Save the desk: ./save.sh blankdesk, so the work survives a restart.


8. How a story arrives
----------------------

  by hand      Posts -> Add story. Title, lead, text, picture, section.

  by file      Tools -> Import -> WordPress -> pick an XML file (WXR).
               The import brings the title, the text, the date, the
               section, the writer and the pictures. The demo files in
               demo/ use this door.

  by code      POST /wp-json/wp/v2/posts with an application password.
               The story arrives as a draft, with its section and its
               writer. The worker sends the language with
               POST /wp-json/change-bulk/v1/language.

  by agent     Settings -> Cowboy MCP holds the MCP connection of an AI
               agent. The connection is inert until someone approves it.

  there is no CSV import, no Word or PDF upload, no mail-to-post and no
  front-end submit. A file from another system becomes an XML file for
  the WordPress importer, or a REST call.

Bulk approve: on Posts -> All stories, tick the rows and pick "Publish
(approve)" from the Bulk actions list. The same action sits on Pages.
It publishes drafts, pending and scheduled rows at once, and moves their
date to now. The notice says how many rows changed and how many were
skipped. A writer has no publish right, so their rows are skipped; a
section editor approves its own sections, a chief editor approves any.


9. What the back office does not do
-----------------------------------

  It does not draw the site. The theme does that.
  It does not make a menu. WordPress -> Appearance -> Menus does.
  It does not build a page with a page builder. The block editor and the
  standing pages are enough.
  It does not count visits. wp-statistics or the hosting does that.
  It does not send mail by itself. The WordPress mail settings do.

The desk is one WordPress for one newspaper. A second paper needs a
second copy of the desk.


10. The checks of this install
-----------------------------

  the 7 plugins are active
  the active theme is ipsum, a plain WordPress theme, so no paper theme
  the 7 sections and 7 pages exist, in English
  Volume I · No. 1
  /subscribe/ prints the three plans on a plain theme
  /podcast/, /account/ and a page answer 200
  one set of og: tags on the front page
