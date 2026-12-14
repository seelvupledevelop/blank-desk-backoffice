# Front page and media (BD-502)

## Front page
- Admin: bd menu -> Front page. Pick published stories. Stored in option bd_front_page (array of IDs).
- Render: bd_front_page_ids() returns the selected IDs. Theme/template consumes them.
- No auto-selection; operator chooses.

## Media rights
- Video embeds require consent (VideoConsent::canEmbed). No embed without consent.
- Media library attachments are managed by WP. No rights changes beyond consent gate.
- No new code beyond documentation.
