=== Blank Desk Ad & Tracker Notice ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.2.0
License: GPL-2.0-or-later

Checks if the Advert block and the statistics tracker are enabled on this site, and warns readers with a floating notice in the active theme.

== Description ==
Two checks run on every request:
* Advert block: Blank Desk Blocks is active, change/blocks-ad is registered and it is not switched off on the Layout blocks screen.
* Statistics tracker: Blank Desk StatDesk is active, the consent gate is present and the beacon script exists. StatDesk fails closed without the consent gate.

When either check is on, readers see a floating window in the bottom-right corner. It lists what is on in a short notice. An expandable "How to limit ads and tracking" section gives exact Google Chrome settings and recommends two add-ons: Privacy Badger from EFF (Electronic Frontier Foundation) and Ghostery from Ghostery GmbH. It links to the cookie choice when Blank Desk Consent is active, and closes with the close button, "I understand" or Escape. The dismissal is stored in localStorage for 7 days on that device.

The floating window uses the active Eclectic Edition theme colours and fonts through CSS variables (--bg, --bg-2, --ink, --rule, --accent, --f-ui, --f-display, --f-mono). The fallbacks give a neutral card on other themes.

Site admins get:
* A warning notice on admin screens while either check is on.
* A one-time setup advice to turn off the Advert block and statistics tracker for this website if it should not use them.
* An Ad & Tracker screen under Blank Desk with both checks, their details and links to the screens that change them.

== Filters ==
* bd_atn_advert_block_enabled and bd_atn_advert_block_detail
* bd_atn_tracker_enabled and bd_atn_tracker_detail

== Tests ==
wp eval-file wp-content/plugins/blank-desk-ad-tracker-notice/tests/live-ad-tracker-notice.php --allow-root
