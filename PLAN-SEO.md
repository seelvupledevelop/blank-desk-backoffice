Plan: the search page writes itself
===================================

Goal
----

An editor uploads a story. The story goes live. The search data of the story
is ready at the same moment. Nobody fills a second form.

The desk is backend only, and it works with any theme.

What is automatic now
---------------------

The plugin is change-seo. It is already in this folder. The new part is
inc/auto.php, and it is on by default.

When a story is published, the plugin writes these values itself:

  search title      the title pattern ({title} — {paper}); when that is longer
                    than 60 characters, the plain title, cut at a word
  description       the lead, then the first 30 words of the text, cut at 160
                    characters; a short text takes the title in front
  focus keyword     a tag of the story, then the category, then the first
                    words of the title; every answer is a piece of the title
  schema type       NewsArticle for a story, WebPage for a page, Article for
                    an episode
  share picture     the picture of the story, when the story has one
  picture alt text  the title, when the story has a picture and no alt text

The plugin never overwrites a value that an editor typed.

The fill runs on the WordPress save hooks. That means it also runs for:

  a story from the classic editor
  a story from the block editor
  a story from the REST interface
  an imported story (Tools -> Import)
  a story from the bulk screen
  a scheduled story at the moment it goes live

The front end needs nothing. The tags were already printed by the plugin:
one title, one description, one canonical link, one robots line, the share
card and the schema.

The switch and the switchboard
------------------------------

  Articles -> SEO settings -> Automatic
      fill on publish            on
      focus keyword              on

  Articles -> Site audit
      "Fill the empty fields (N stories)" runs the same fill on the whole
      library, one time. It says how many stories it changed.

What stays manual
-----------------

The plugin does not rewrite the text. These findings of the audit stay for a
person:

  duplicate titles and duplicate descriptions   two stories share a text
  no picture alt text                           the story has no picture
  no subheading, no internal link, short text   the text itself

A story with no picture cannot get a share picture. Set a default picture in
SEO settings, and the share card of those stories gets it.

Setup, once
-----------

1. Turn change-seo on in Plugins.
2. Articles -> SEO settings: the title pattern, the default description, the
   default picture, the publisher name and emblem.
3. Articles -> Site audit: "Fill the empty fields", for the stories that were
   live before the plugin.

Nothing else. The next story fills itself.

Checks of this change
---------------------

  a new story gets title, description, keyword, schema and the mark  pass
  a typed description and a typed keyword survive a re-save            pass
  a page gets WebPage, a story gets NewsArticle                        pass
  a story with no text gets the title, then the paper name             pass
  the audit button fills a story and returns "filled=1"                pass
  the settings screen shows the two switches                           pass
  the story page prints description, canonical, robots and schema      pass
  home page and story page answer 200                                  pass

Optional next steps
-------------------

  IndexNow          tell Bing and Yandex about a new story at once
  picture check     ask for an alt text when a picture has none
  import map        copy the search data of a foreign story on import
  share preview     show the Google and the social card in the editor
