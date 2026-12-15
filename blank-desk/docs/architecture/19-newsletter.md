# 19 Newsletter — Custom, for Plain Global

Status: built 2026-12-15. This file is the design and the proof. It replaces the MailPoet idea: no MailPoet is installed. The custom plugin `blank-desk-newsletter` does the job.

## 1. What the owner asked

- Newsletter lists, opt-ins and campaign management inside WordPress.
- Three lists: Rome Italian, Rome English, Global. A good fit for these three desks.
- Subscription consent stays apart from paid membership. A reader can subscribe without paying. A paid reader is not subscribed by default.
- Automatic post-to-email campaigns stay off unless the owner turns them on.
- One editor for a person to edit text, images and other things. Hermes AI can use the same editor.
- Automatic Morning mail.

## 2. Owners — one home per fact

- `blank-desk-newsletter` owns list definitions, campaign drafts (`bd_nl_campaign`), the one editor, the Morning mail plan and queue, and the daily Morning mail tick.
- `blank-desk-readers` owns the subscriber row, double opt-in, consent, suppression and the mail sender (`bd_newsletter`, `bd_consent`, `bd_campaign_send_batch`).
- `blank-desk-automation` owns the Hermes command surface. It never writes a subscriber row.
- `blank-desk-guard` owns the service scopes, including `newsletter:draft`.

No second subscriber table exists. A test checks that.

## 3. Lists and opt-in

- Lists: `rome-it` (Rome, Italian), `rome-en` (Rome, English), `global` (Global, all desks).
- Subscribe writes one row in readers through `bd_newsletter_subscribe()`. New rows start `pending`. A confirm link makes them `confirmed`. Only `confirmed` rows get mail.
- Unsubscribe is one click, signed, and never deletes the reader account.
- Bounces suppress the address after three soft bounces or one hard bounce. Suppression and bounce state live in `bd_newsletter.status`; `soft_bounce_count` holds soft bounces (schema v7 migrates the old option maps once).
- Campaign batches page confirmed recipients by keyset (`after_id`); job payloads never copy the suppression list.

## 4. The one editor

- One editor screen (`bd-newsletter`): list, subject, body with text, images and other blocks (`wp_editor` with media buttons). A person and Hermes AI use the same save path `bd_nl_save()`.
- Body keeps post HTML only (`wp_kses_post`). Subject is plain text. Draft status first. A save never sends mail.
- The sender uses the campaign subject and body when the job carries a campaign id. The story list is still added by the system below the edited body.

## 5. Morning mail

- `bd_nl_morning_plan()` picks the newest published stories for the list desk and language.
- `bd_nl_morning_body()` builds a draft body from them: headline, lead image of the newest story, story links.
- `bd_nl_morning_queue()` writes one draft and one `newsletter` job. It runs only when option `bd_nl_morning_enabled` is on.
- The daily tick `bd_nl_morning_tick()` runs on `bd_cron_tick` (real cron, never WP-Cron). It queues once a day per list in option `bd_nl_morning_lists` (default all three). The last run per list is in `bd_nl_morning_last_<list>`.
- Automatic post-to-email has no caller. Option `bd_nl_auto_post_to_email` stays off. A test fires a publish event and checks that no campaign row appears.

## 6. Hermes AI

- Commands in `bd_ai_commands()`: `draft-newsletter` (create or edit a draft), `queue-morning-mail` (queue Morning mail for one or all lists). Both go through `bd_automation_run_ai_command()`, the same gate as every command.
- Abilities: `newsletter:draft` and `distribution:queue`. A service identity needs both scopes. The seed grants Hermes `stories:read`, `stories:create`, `newsletter:draft`, `distribution:queue`. The operator can change scopes on the Health screen.
- `queue-morning-mail` still respects `bd_nl_morning_enabled`. Hermes cannot force Morning mail while it is off.
- Hermes cannot publish a campaign by itself: drafting and queueing only. Sending happens in the cron worker.

## 7. GDPR limits

- No recipient data in campaign rows. Campaign rows hold list, subject, body, status, creator, times.
- Subscriber export and erase stay with the readers privacy flow. Erase anonymises; suppression stays so a banned address is not re-added.
- Mail bodies never carry personal data.

## 8. Proof

- `live-newsletter.php` (50 checks): lists, subscribe, draft save and sanitise, auto post off, Morning mail off and on, daily tick once a day, Hermes draft and morning commands, REST draft route, screen render. It also proves the Morning mail schedule end to end with a real cron run: one `bd_cron_run` tick queues one draft and one `newsletter` job per list, an edit through `bd_nl_save` changes the subject and body, the next tick sends exactly one mail with the edited subject and body, and a third tick the same day queues and sends nothing.
- `live-campaign.php`: sender uses campaign subject and body; bounce and unsubscribe still work.
- `live-automation.php`: 14 commands in the map and in `schemas/commands.json`.
- Full gate: 48 suites, 1,464 passed, 0 failed, on staging and plain (2026-12-15). Focused suites were rerun for `PERF-CAMPAIGN-STORAGE`; the full two-stack gate was not rerun after it.
