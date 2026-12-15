=== Blank Desk Media ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Podcast uploads, show and episode feeds, audio metadata, transcripts, video embeds and YouTube upload jobs separated from permission to publish publicly.

Front-end player shortcode: [bd_podcast_player show="main" episode=""]. It plays the episode MP3 in the browser with a cover, a play button, a seekable waveform and Save to Spotify, Share, Subscribe and Description actions. Show settings add the cover, Spotify show URL and the iTunes tags Spotify reads from the feed.

== Standalone use ==
The plugin folder is self-contained. It carries a bundled copy of the shared Blank Desk classes and loads them only when Blank Desk Core is not active. When Core is active, the shared classes and functions are reused, never duplicated at runtime.

== Data and safety ==
No secrets are stored in the plugin folder. The plugin never sends email, publishes a post or spends money by itself. Operator decisions stay in the admin screens and audit log.
