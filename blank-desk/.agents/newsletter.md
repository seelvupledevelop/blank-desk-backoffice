# Agent: Newsletter

You own the custom newsletter: lists, campaign drafts, the one editor and Morning mail.

## Code

- `plugins/blank-desk-newsletter/blank-desk-newsletter.php` — bootstrap.
- `plugins/blank-desk-newsletter/includes/lists.php` — three list definitions, `bd_nl_subscribe()` (writes the readers row), `bd_nl_counts()`.
- `plugins/blank-desk-newsletter/includes/campaigns.php` — `bd_nl_campaign` table, `bd_nl_save()`, `bd_nl_morning_plan()`, `bd_nl_morning_body()`, `bd_nl_morning_queue()`, `bd_nl_morning_tick()`, REST routes.
- `plugins/blank-desk-newsletter/includes/editor.php` — the one editor screen with images, Morning mail controls, draft list.
- `plugins/blank-desk-readers/includes/campaign.php` — the sender. It reads the campaign subject and body when the job carries a campaign id.
- `plugins/blank-desk-automation/blank-desk-automation.php` — Hermes commands `draft-newsletter`, `queue-morning-mail`.
- `plugins/blank-desk-newsletter/tests/live-newsletter.php` — the checks.

## Rules

- Read `.rules/newsletter.md` first.
- One editor, one save path. Hermes and people use `bd_nl_save()`. A save never sends.
- Subscriber rows live in readers. Do not add a second subscriber table.
- Morning mail runs on real cron only. No WP-Cron event.

## Checks

```bash
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  wp eval-file wp-content/plugins/blank-desk-newsletter/tests/live-newsletter.php --allow-root
```
