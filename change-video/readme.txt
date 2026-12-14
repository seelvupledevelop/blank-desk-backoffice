=== Change Video ===
Plugin Name: Change Video
Version: 0.1.5
Requires at least: 6.6
Requires PHP: 8.0
License: MIT
Text Domain: change-video

A YouTube or Vimeo film in a story. The film plays in the page, or it opens
in a popup. The desk holds the card, the player, the popup and the address, so
any theme works and no theme file changes.

== What a writer does ==

Put one shortcode in a story:

  [change_video url="https://youtu.be/3qyhgV0Zew0" title="The film"]

  [change_video]https://vimeo.com/81527238[/change_video]

The reader sees a picture with a play sign, or a text link for a film with no
picture. One click opens the film in a popup over the page. The close button,
the key Esc and a click on the dark place close it again. The keyboard stays
in the popup: the key Tab goes from the close button into the film, so a
reader with no mouse plays the film. Shift and Tab, or Tab past the film,
come back to the close button.

== A film inside the page ==

Add inline="1" and the film plays in the story, like a picture. Nothing opens
over the page.

  [change_video url="https://youtu.be/ID" title="The film" inline="1"]

Add poster="1" and the picture comes first; the film starts in the same place
when the reader clicks it. The player waits, so the page holds no film until
someone asks for one.

  [change_video url="https://youtu.be/ID" inline="1" poster="1"]

A film inside the page does not start by itself. Say autoplay="1" to start it.

== What a theme does ==

Print one plain call, or nothing at all: a story prints its own card.

  change_video_popup( $url, array( 'title' => 'The film' ) )
  change_video_player( $url, array( 'poster' => true ) )

  change_video_platform( $url )          youtube, vimeo, or ''
  change_video_thumb( $url, $size )      the picture, '' for Vimeo
  change_video_embed_url( $url, $auto )  the address of the player

Every call is plain, with no namespace, and stands behind function_exists(),
so a theme that calls it works when this plugin is off.

The arguments of the card:

  title     the words under the picture
  thumb     your own picture, when the film gives none
  alt       the words of the picture, for a reader who cannot see it
  text      the words of a text link, or a word under the picture
  class     one more class for your own style
  size      large, medium, small or short (the picture of the film)
  poster    true to show the picture first and start the film on a click
  autoplay  true to start the film at once, false to wait (a popup starts
            at once, a film inside the page waits)

== A link alone in a story ==

Off by default. One line turns it on, and then a paragraph that holds one
YouTube or Vimeo link becomes the card:

  add_filter( 'change_video_auto', '__return_true' );

== The player ==

YouTube is asked on youtube-nocookie.com and Vimeo with dnt=1, so the reader
gets no cookie of the video host before the film starts. A site can change
the address with the filter change_video_embed_url.

The picture comes from YouTube itself. It is the large picture when the film
has one, and the medium picture when it has not, so the card never shows a
broken picture. A reader who loses the picture on the way gets the medium
picture in its place. Vimeo keeps its picture behind an API, so a Vimeo film
prints a text link; give the shortcode a thumb to print a picture instead.

The desk asks YouTube once for each film and keeps the answer for a month. A
site that cannot reach the internet keeps the medium picture, the one every
film has:

  add_filter( 'change_video_large_check', '__return_false' );

== Files ==

  change-video.php   the plugin
  inc/helpers.php    the words and the reading of a link
  inc/embed.php      the player address and the picture
  inc/render.php     the card, the player inside the page and their files
  inc/shortcode.php  the shortcode
  inc/auto.php       a link alone in a story
  inc/api.php        the five plain calls
  assets/video.css   the card and the popup
  assets/video.js    the open and the close
