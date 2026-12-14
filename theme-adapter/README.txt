theme adapter (eclectic)
=======================

These three files are the eclectic theme's adapter for the two plugins. The
theme keeps its design and calls the plugin functions. The plugin holds the
logic, so another theme needs no adapter.

The copies here are the deployed files, taken from the running site. Copy them
back over the theme to keep the adapter as tested:

  functions.php        declares the support of the subscribe page and the
                       paywall box, and loads the theme's own includes
  inc/article.php      puts the story text through the paywall cut and the
                       paywall box, and keeps the account page's forms
  inc/subscribe.php    the designed subscribe page: plan cards, the form and
                       the words, all from the plugin

Target path in a site:

  wp-content/themes/eclectic/functions.php
  wp-content/themes/eclectic/inc/article.php
  wp-content/themes/eclectic/inc/subscribe.php

The other theme files are the design (templates, CSS, shell) and do not call
the plugins.

Advertising islands (change-ads 0.3.0)
--------------------------------------

The theme needs no adapter for an island. The plugin holds the island and the
desk decides what runs and where. If the theme names the place, the island
shows there:

  <!--render:ad:header-->            a design marker
  <div data-change-island="header"></div>
  <?php change_ad_place( 'header' ); ?>
  [change_ad place="header"]

If the theme names no place, the plugin still puts the page island in, once,
before </main> (option island_auto). /account/ and /subscribe/ stay clear
unless the desk writes them out of island_exclude.

The full names, classes and fields: change-ads/readme.txt.

Languages and editions
-----------------------

An island may run in some languages and some editions only. The desk keeps the
lists; the theme names nothing new. A theme with its own edition or language
switch returns it with a filter:

  add_filter( 'change_ads_language', fn() => pll_current_language( 'slug' ) );
  add_filter( 'change_ads_edition',  fn() => my_theme_edition() );

