=== Change Blocks ===
Contributors: change
Tags: news, newspaper, front page, blocks, shortcodes
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.7.0
License: MIT
License URI: https://opensource.org/licenses/MIT

The front page of the paper as widgets. Three looks. It works with any theme, and a theme changes nothing.

== Description ==

Change Blocks gives a news desk the parts of a newspaper front page: an
article grid, a row of compact cards, a headline list, a ticker, a carousel,
a headliner with a flag, and a section head.

Each part comes in three looks: Traditional, Light and Dark. A look sits on
the part, never on the site, so one page can hold a dark tape above a light
grid. The blocks ask the server for their HTML, so the editor canvas, the
preview and the live page show the same thing.

The plugin is backend only. It uses no theme file and it adds nothing to the
theme. The parts show with any theme, and a theme that changes nothing keeps
its own design around them.

Three doors reach the same renderer:

* a block, in the block editor
* a shortcode, in the text of a page or a story
* a plain call, in a theme template

= Shortcodes =

* `[change_tape count="5" source="city-desk" speed="normal" time="1"]` one rolling line of headlines
* `[change_headlines count="4" time="1"]` the same list, still
* `[change_cards count="3" picture="1"]` a row of compact cards
* `[change_carousel mode="arrows" count="6" excerpt="1"]` mode is arrows, side, auto or plain
* `[change_headliner count="4" label="Urgent"]` a narrow list with a flag and a time
* `[change_grid count="8" columns="3" excerpt="1" picture="1" feature="1"]` the article grid
* `[change_section_head title="Economy" link="Latest" link_url="/category/economy"]` a heading and one link
* `[change_market_ticker kind="stocks" label="Markets" move="1" speed="45"]` the price tape, from change-market
* `[change_market_quotes symbols="AAPL,MSFT,SPY" layout="cards"]` quote cards or a screener line

Every shortcode takes `look="traditional|light|dark"` and `fade="1"`. Every
value is cleaned before it is used. An unknown name is not a setting, and it
prints nothing about it. A shortcode in a feed prints the words and the links,
without the stylesheet and the script.

= Plain calls =

A theme, a child theme or another plugin calls these. Each returns a string,
and each is safe to call twice.

* `change_blocks( $name, $args )` one widget as HTML, by name
* `change_blocks_render( $name, $args )` the same, with the long name
* `change_blocks_ticker( $args )`
* `change_blocks_headlines( $args )`
* `change_blocks_cards( $args )`
* `change_blocks_carousel( $args )`
* `change_blocks_headliner( $args )`
* `change_blocks_grid( $args )`
* `change_blocks_section_head( $args )`
* `change_blocks_market_ticker( $args )` the price tape
* `change_blocks_market_quotes( $symbols, $args )` quote cards or a screener line
* `change_blocks_look()` the default look of the desk, as a word
* `change_blocks_place( $name, $where )` put a tape in a place

A theme template:

```
<aside class="front-rail">
  <?php
  if ( function_exists( 'change_blocks_headliner' ) ) {
      echo change_blocks_headliner( array( 'count' => 4, 'look' => 'dark' ) );
  }
  ?>
</aside>
```

A theme that runs without the plugin prints nothing and shows no notice.

= The places =

A tape may sit inside the page, along the top, or in a rail at a side. One
place holds one tape. The top bar is one line, 40px high. A rail shows from
900px and keeps a page margin of 260px, so it never covers the text. A theme
that does not call wp_body_open still gets the bar.

= The screen =

Articles -> Layout blocks holds the default look, the on and off switch of
every block, the places of the two tapes, and the code to copy. The screen
shows its words in English and in Hungarian, by the language of the desk.

= Filters =

* `change_blocks_blocks` the list of blocks, before they register
* `change_blocks_query_args` the arguments of the story query
* `change_blocks_markup` the HTML of one widget, before it returns

== Installation ==

1. Put the folder `change-blocks` in `wp-content/plugins/`.
2. Activate the plugin on the Plugins screen.
3. Open Articles -> Layout blocks and pick the default look.
4. Place a block in a page, or a shortcode in the text.

== Frequently Asked Questions ==

= Does it change my theme? =

No. A block prints its own wrapper, and the look tokens sit on that wrapper.
No token is set on the root of the page.

= Can I use it without the block editor? =

Yes. The seven shortcodes and the plain calls print the same HTML as the
blocks, because the three doors call one renderer.

= Do the fonts come from Google? =

One request carries the four families, and it loads only on a page that holds
a block or a shortcode. A site that must not call Google sets the option
"local fonts" and the stylesheet uses its own fallback stack.

= What does a block need? =

Published stories. A draft, a private story, a story in the bin and a
password-protected story never appear.

== Screenshots ==

1. A page with the three looks: Traditional, Light and Dark.
2. The screen under Articles: the look cards and the block table.

== Changelog ==

= 0.7.0 =
* Three new blocks: the pull quote with the gold shine, a line of text with the gold gradient, and the ad plate.
* The fade switch: a block enters once as it comes into view. With no script it is simply there.
* The shine runs once, on the span, and stands still when the reader asks for less motion.
* The ad plate takes a change-ads place. With no place, or no creative, the house plate shows, and the word Advertisement is always on the block.
* Responsive rules follow the sample pages: the grid, the rail, the headliner, the quote, the text and the plate all step down at 1024, 720, 640 and 400 px.

= 0.6.2 =
* The places table asks each tape for its own speed: seconds for the price tape, slow, normal or fast for the news tape.

= 0.6.1 =
* `[change_ticker]` is a second name for the news tape, but only when change-market is not active. While change-market is on, the name stays the price tape.
* The Articles screen says which name to use.

= 0.6.0 =
* The command door: thirteen verbs, four surfaces, block ids, dry run, reset, the log, the rate limit and the signed hook.
* The Articles screen gains the log and its Undo button.

= 0.5.0 =
* The two market blocks: the price tape and the quote cards, from change-market, in the three looks.
* The four places: inside, top, side-left and side-right, with the top bar and the two rails.
* The screen gains the places table and the change-market version.
* The news tape shortcode is now `change_tape`, because `change_ticker` belongs to change-market.

= 0.4.0 =
* The shortcodes and the plain calls: the second and third door to the same renderer.
* The Articles screen: the default look, the on and off switch of every block, the code to copy.
* The markup filter, and the block list filter.
* The stylesheet and the script load for a page that holds a shortcode too.

= 0.3.0 =
* The row of compact cards, `change/blocks-cards`.

= 0.2.0 =
* The ticker, the carousel with four modes, the headliner, and the script that moves them.

= 0.1.0 =
* The frame, the story query, the article grid, the headline list, the section head, and the three looks.

== Upgrade Notice ==

= 0.4.0 =
The shortcodes, the theme calls and the screen under Articles.
