=== Change Series ===
Plugin Name: Change Series
Version: 0.1.0
Requires at least: 6.6
Requires PHP: 8.0
License: MIT
Text Domain: change-series

Issues and series of the paper. A story joins a series and takes a place in
it. The desk prints the series box under the story, the next and previous
part, the list of every series, the widget of one series and the page of one
series, on any theme.

The desk holds the data. The theme changes the look only. The reader side
comes from the plugin, so no theme file is needed.

== What it does ==

  a series        a taxonomy of the stories: an issue, a set of lessons, the
                  chapters of one story. Every series has a description and a
                  cover picture.
  the place       a story has a place in its series, 1 is first. A story with
                  no place follows the numbered ones, by the date.
  the box         "Part 3 of 8 in the series Name", the parts in order, and
                  the next and the previous part. It prints by itself under
                  the story, on any theme. It can go before the story or stay
                  off.
  the page        /series/the-name/ shows the cover, the name, the words and
                  the parts in reading order, on any theme. A theme that
                  carries taxonomy-change_series.php keeps its own page.
  the list        every series of the desk as cards: cover, name, count, words.
  the widget      one series and its parts in any sidebar or footer: a title, the
                  series, how many parts and the look.
  the order       the screen puts the parts in one table: move a part up or
                  down, publish every part, or give every part back to draft.
  the filter      the Posts screen carries a Series column and a filter, so
                  an editor finds the stories of one series in one click.
  the language    the box, the widget and the page read in the language of
                  the desk, like the issue line.

== The series in a story ==

The story screen has the Series box of WordPress, with every series and the
field for a new one. Under it sits the box "Place in the series":

  Place    1 is first. 0 puts the story after the numbered parts, by date.

The reader sees the place in the list, so the numbers always run 1 to the end.
The place sets the reading order; a place of 0 appends the new story.

A series holds a cover picture (its address), a description and a place in the
list of series. All three sit on the series screen: Posts -> Series.

== The language ==

The box, the widget and the page say their words in the language of the desk.
The setting is Desk settings -> Language, the same setting that gives the
issue line. The table holds 36 languages, so a paper in German reads
"Teil 2 von 3 der Serie", in French "Partie 2 sur 3 de la série", and in
Arabic "الجزء 2 من 3 في السلسلة".

A language of the right to left reads the other way: the page carries
dir="rtl", the numbers sit on the right, and the arrow of the back link
points right.

A language the table does not hold, or a word the table leaves empty, reads
in English. The words of the desk screens stay in the two languages of the
desk tools.

The filter `change_series_words` gives a paper its own word for a language:

  add_filter( 'change_series_words', function ( array $list ): array {
      $list['eo']['read'] = 'Legi la serion';
      return $list;
  } );

The keys: part_of, prev, next, parts_nav, parts, part_one, series, no_parts,
no_series, read. A word with %1$s and more takes the values of the call.

== The widget ==

The widget "Series" shows one series and its parts in any sidebar or footer
of any theme. It takes four values:

  Title             the line above the parts. Empty: no line.
  Series            one series of the desk, or "The series of the page"
  How many parts    1 to 50
  Look              plain, panel, paper or dark

"The series of the page" takes the series of the story on the page, or the
series of the series page. A page with no series prints no widget.

== A writer pastes one code ==

  [change_series_box]                      the box of the series of the story
  [change_series_box design="paper"]       the box in a printed look
  [change_series_box show_list="0"]        the line and the next part only
  [change_series_nav]                      the next and the previous part
  [change_series_posts series="the-name"]  the parts of one series
  [change_series_list limit="12"]          every series of the desk

The box prints by itself, so a writer needs no code for it.

== The four looks ==

A part takes design="plain", "panel", "paper" or "dark". The words and the
markup stay the same; only the colour and the frame change.

  design="plain"   the look of the theme
  design="panel"   a white box with a line and a rounded corner
  design="paper"   cream, a serif font and a rule, like a printed page
  design="dark"    a dark band with light words

== What a theme does ==

Print one plain call, or nothing at all.

  change_series_fields( $post )          the series, the place, the next part
  change_series_box( $post, $args )      the box, printed
  change_series_box_html( $post, $args ) the box, as a string
  change_series_nav( $post )             the next and the previous part
  change_series_posts( 'the-name' )      the parts of one series
  change_series_list()                   every series of the desk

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

Every call is plain, with no namespace, and stands behind function_exists(),
so a theme that calls it works when this plugin is off.

== The order of the parts ==

The screen of the plugin, Posts -> Series order, lists every series with its
parts in reading order:

  the arrows    move one part up or down, and write the new order
  publish all   the drafts, the waiting and the scheduled parts go live
  unpublish all the published parts go back to draft

A part is a story, so the screen names its state and its day. The Posts
screen carries a Series column and a filter, so an editor finds the stories
of one series in one click.

== The markup ==

  .change-series, --plain, --panel, --paper, --dark
  .change-series__line, __title, __list, __item, __num, __name
  .is-current                 the story of the page
  .change-series-nav, __prev, __next, __word, __title
  .change-series-index, --plain, --panel, --paper, --dark
  .change-series-index__grid, __title, __empty
  .change-series-card, __cover, __body, __name, __count, __lead, __go
  .change-series-page, __head, __cover, __kicker, __title, __lead,
  __count, __list, __item, __num, __body, __name, __date, __foot

The page of one series stands alone. A theme that wants its own page makes
taxonomy-change_series.php and uses the calls above.

== Where this comes from ==

The desk read one plugin of another owner before this one.

  PublishPress Series (organize-series 3.2.0, 2,000+ installs, 4.5/5 on
  WordPress.org, PHP 8.2, updated 12 November 2026) is the reference for the
  series: a post joins a series, the parts have an order and a new part can
  go into the middle, the story shows where it stands, the Posts screen
  filters by series, and the Publish Series screen orders and publishes the
  whole series. Its custom post types, several series for one post, the
  shortcodes, the extra words of the templates and the groups belong to the
  paid version.

This plugin takes the free behaviour: the series, the order, the box, the
navigation, the filter, the whole-series publish, and the page and the list
of series on any theme. A story sits in one series, as in the free version.

== Files ==

  change-series.php    the plugin
  inc/helpers.php      the settings and the two words of the desk tools
  inc/words.php        the words of the box and the page, 36 languages
  inc/series.php       the taxonomy, the cover, the place, the order
  inc/render.php       the box, the navigation, the parts and the list
  inc/box.php          the place of a story and the box under the story
  inc/archive.php      the page of one series
  inc/shortcode.php    the five shortcodes
  inc/screen.php       the screen, the filter and the save steps
  inc/api.php          the six plain calls
  inc/widget.php       the widget of one series
  templates/series.php the page of one series
  assets/series.css    the look of the parts

== Changelog ==

= 0.1.0 =
* The series taxonomy, the place of a story, the cover and the order.
* The box under the story, the navigation, the parts of a series, the list.
* The page of one series on any theme.
* The screen: the order of the parts, publish all and unpublish all.
* The Series column and the filter on the Posts screen.
* Six plain calls and five shortcodes.
* The widget "Series": one series and its parts in any sidebar or footer.
* The box and the page read in the 36 languages of the desk, right to left
  for Arabic, Persian and Hebrew.
