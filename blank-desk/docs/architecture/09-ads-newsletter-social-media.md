# 09 Ads, Newsletter, Social, Media

## Ads: slots, placements, house ads and ads.txt
`bd_ad_for($ctx, $consent)` reads the `bd_ad_campaigns` option and returns one campaign when edition, language and section match and consent is true.
Slots come from `bd_ad_slot_registry()`: five names, the sizes each allows and the page position, with `story_after_article` naming `core/paragraph` as its block boundary. Real ads live in table `bd_ad_placements` (desk, language, slot, size, campaign, network, unit, house, active, weight, start, end); the older option `bd_ad_slots` stays as the fallback and the table always wins. One prepared query picks the row: active, inside the date window, highest weight, matching desk and language.
`bd_ad_slot_html()` renders one ad or nothing. House rows print a link with `rel="sponsored"`. A `render_block` filter puts the story ad after the first paragraph, once per page, only on a published single story, never in admin, AJAX or REST.
`/ads.txt` is served from option `bd_ads_txt_lines` as `text/plain`, 404 when empty.
Absent: script isolation from Hermes, ad rotation counters, per-desk ad rights.

## Newsletter: list, double opt-in and a sender
- `bd_jobs` is the only store. One row per job: kind, target, payload, status, external_id, attempts, started_at, finished_at, last_error, created_at.
- `bd_queue_social()` writes a `social_post` job with the canonical URL, only for a published story, `live_send=false`.
- `bd_campaign_queue()` writes a `newsletter` job with edition, language, story ids and progress counts. The cron runner `bd_campaign_send_batch` in readers sends it in batches of `bd_campaign_batch` (default 25). Each batch appends to the payload and a job with batches left goes back to `queued`.
- `bd_queue_newsletter()` (distribution) writes the same shape without progress. The reader sender accepts both.
- Every campaign mail carries `List-Unsubscribe` (RFC 8058, one-click, root path `/wp-json/blank-desk/v1/newsletter/unsubscribe`, mac via `wp_salt`). A test send writes one `[TEST]` mail.
- Bounces: three failed sends, or one hard bounce from `POST /wp-json/blank-desk/v1/newsletter/bounce` (HMAC, header `X-BD-Secret`), suppress the address. Suppressed addresses are never mailed again.
- The reader newsletter list, double opt-in, consent rows and suppression live in `blank-desk-readers` (`bd_newsletter`, `bd_consent`). Distribution does not own the list.
Absent: provider credentials, automatic bounce parsing from SMTP codes, retries. Bounces arrive through the endpoint or the three-strike rule.

## Podcast: in use
RSS at `/feed/podcast/` from the `bd_podcast_episodes` option: enclosure, bytes, MIME type, duration, stable GUID. Import keeps old GUIDs.

## Video and upload: queue only
- Embed needs consent and a provider id; without consent the page shows a plain link.
- `bd_queue_youtube_upload()` writes a private `youtube_upload` job. No OAuth, no upload, no rights metadata.
- The media library has no attachments (`assets=0`); episodes and jobs are the only media records.
