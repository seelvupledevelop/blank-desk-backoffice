# 09 Ads, Newsletter, Social, Media

## Ads: slots, placements, house ads and ads.txt
`bd_ad_for($ctx, $consent)` reads the `bd_ad_campaigns` option and returns one campaign when edition, language and section match and consent is true.
Slots come from `bd_ad_slot_registry()`: five names, the sizes each allows and the page position, with `story_after_article` naming `core/paragraph` as its block boundary. Real ads live in table `bd_ad_placements` (desk, language, slot, size, campaign, network, unit, house, active, weight, approval, approved_by, approved_at, start, end); the older option `bd_ad_slots` stays as the fallback and the table always wins. One prepared query picks the row: approved, active, inside the date window, highest weight, matching desk and language. A new third-party row starts `approval=pending` and renders nothing. House rows are first-party and approved on save. `bd_ad_placement_approve()` / `bd_ad_placement_reject()` are operator decisions; only `manage_options` may call them. Hermes can call `bd_ad_placement_propose()` and gets a pending row.
`bd_ad_slot_html()` renders one ad or nothing. House rows print a link with `rel="sponsored"`. A `render_block` filter puts the story ad after the first paragraph, once per page, only on a published single story, never in admin, AJAX or REST.
`/ads.txt` is served from option `bd_ads_txt_lines` as `text/plain`, 404 when empty.
Absent: script isolation from Hermes, ad rotation counters, per-desk ad rights.

## Newsletter: list, double opt-in and a sender
- `bd_jobs` is the only store. One row per job: kind, target, payload, status, external_id, attempts, started_at, finished_at, last_error, created_at.
- `bd_queue_social()` writes a `social_post` job with the final WordPress URL, only for a published story, `live_send=false`, status `pending_approval`. It does not go to the worker until `bd_social_approve()` moves it to `queued`; `bd_social_reject()` keeps it out. The Distribution screen lists the pending posts.
- `bd_campaign_queue()` writes a `newsletter` job with edition, language, story ids and progress counts. The cron runner `bd_campaign_send_batch` in readers sends it in batches of `bd_campaign_batch` (default 25). Each batch appends to the payload and a job with batches left goes back to `queued`.
- `bd_queue_newsletter()` (distribution) writes the same shape without progress. The reader sender accepts both.
- Every campaign mail carries `List-Unsubscribe` (RFC 8058, one-click, root path `/wp-json/blank-desk/v1/newsletter/unsubscribe`, mac via `wp_salt`). A test send writes one `[TEST]` mail.
- Bounces: three failed sends, or one hard bounce from `POST /wp-json/blank-desk/v1/newsletter/bounce` (HMAC, header `X-BD-Secret`), suppress the address. Suppressed addresses are never mailed again.
- The reader newsletter list, double opt-in, consent rows and suppression live in `blank-desk-readers` (`bd_newsletter`, `bd_consent`). Distribution does not own the list.
The newsletter plugin (`docs/architecture/19-newsletter.md`): three lists (`rome-it`, `rome-en`, `global`), one editor screen (`bd-newsletter`) with text, images and other blocks. `bd_nl_save()` is the one save path for people and Hermes; a save writes a draft and never sends. The sender uses the campaign subject and body when the job carries a campaign id, then adds the story list. Morning mail: `bd_nl_morning_queue()` writes one draft built from the newest stories (headline, lead image, links) and one `newsletter` job; the daily tick on `bd_cron_tick` queues it once a day per list, only when `bd_nl_morning_enabled` is on. Hermes commands: `draft-newsletter` (scope `newsletter:draft`) and `queue-morning-mail` (scope `distribution:queue`); Hermes cannot send while Morning mail is off. Automatic post-to-email is off.
Absent: provider credentials, automatic bounce parsing from SMTP codes, retries. Bounces arrive through the endpoint or the three-strike rule.

## Podcast: upload, metadata and feeds
- `bd_podcast_upload()` accepts an upload or an existing audio attachment. It validates `audio/*`, size, show slug and title, stores bytes, MIME and duration, saves transcript text as a transcript file (or accepts a transcript URL), and creates an attachment.
- RSS at `/feed/podcast/` and `/feed/podcast/{show}/` from `bd_podcast_episodes`: enclosure, bytes, MIME type, duration, description, `podcast:transcript`, stable GUID. Import keeps old GUIDs.
- The Podcast screen (`bd-podcast`) has the upload form and the episode list with audio metadata.

## Video and upload
- Embed needs consent and an allowlisted provider id; invalid ids render nothing. Without consent the page shows a plain link.
- `bd_queue_youtube_upload()` writes a private `youtube_upload` job. The upload permission is separate from public publication: `bd_youtube_request_public()` records the operator's public approval, but the upload job's `privacy` stays `private`. `bd_youtube_public_allowed()` / `bd_youtube_public_state()` read the two facts separately.
- No live YouTube upload without OAuth credentials. A refusal is not retried.
