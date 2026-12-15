# Newsletter Plan — Custom lists, one editor, Morning mail

Date: 2026-12-15. Status: built. Design: `docs/architecture/19-newsletter.md`.

## What exists already

- `blank-desk-newsletter` plugin: three lists, campaign drafts table, one editor with images, Morning mail queue function, auto post-to-email off.
- `blank-desk-readers`: subscriber rows, double opt-in, consent, suppression, campaign sender.
- `blank-desk-automation`: Hermes commands, including `queue-newsletter`.

## Stages built in order

### Stage 1 — The editor is real
- The campaign sender reads the campaign row when the job carries a campaign id. Subject and body from the editor go into the mail. Story list still added below.
- Morning mail builds a draft body from the newest stories (headline, lead image, links) instead of an empty body.

### Stage 2 — Morning mail on a schedule
- Daily tick on `bd_cron_tick` (real cron). Once a day per list. Master option `bd_nl_morning_enabled` and per-list option `bd_nl_morning_lists`. Last run per list stored.
- Operator controls on the Newsletter screen: on/off, per-list check boxes, Queue now per list, last run time.

### Stage 3 — Hermes in the editor
- New guard scope `newsletter:draft`.
- New commands: `draft-newsletter`, `queue-morning-mail`. Schema updated (14 commands).
- Seed grants Hermes `newsletter:draft` and `distribution:queue`. Hermes cannot send while Morning mail is off.
- REST draft route for Hermes and operators with the same gate.

### Stage 4 — Proof
- Extend `live-newsletter.php`, `live-campaign.php`, `live-automation.php`.
- Full gate on staging and plain. Update counts, rules, agents, changelog, release zips.

## Decisions made without waiting

- No MailPoet. The custom plugin stays the only newsletter owner.
- No new scope grant prompt: Hermes gets the two scopes at seed, as the owner asked Hermes to be able to use the editor. The operator can remove a scope any time on the Health screen.
- Morning mail default: off. Per-list default when on: all three lists.
- Draft body and story list both go into the mail. The edited body comes first.
