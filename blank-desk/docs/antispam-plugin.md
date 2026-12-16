# Blank Desk Anti-Spam (SpamDesk)

Plugin folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-antispam/`
Sale name: `Wordpress-Anti-Spam--SpamDesk` ("Anti-Spam")
Version: 1.0.0
Requires: WordPress 6.5+, PHP 8.2+
Standalone: yes. No sibling plugin file is included or required.

## What it does

Blank Desk Anti-Spam replaces the Akismet workflow with a local filter that protects WordPress comments and contact forms. It needs no API key, account, subscription or outside service. Every check runs on this site.

The plugin combines three layers:

1. Hard rules: allowlist, honeypot field, minimum submit time, blocklist (email, domain, keyword, IP hash) and per-sender rate limit.
2. Transparent clues: links and shorteners, risky domains, promotional and multilingual spam phrases, capital letters, repeated characters, phone-like strings, gibberish, disposable or invalid email domains, missing or script-like user agent, and whole-message pattern rules (income promises, SEO/backlink offers, follower sales, tech-support scams).
3. Local classifier: a Naive Bayes model over word and bigram tokens, seeded with 62 spam and 82 safe multilingual examples and trained again by site feedback. The final score is `sigmoid(nb_factor * nb_log_odds + heuristic_points)`, where the NB log-odds are capped at ±6 and negative token evidence counts less than positive so that a safe-looking vocabulary cannot cancel explicit spam clues.

Default thresholds: spam 0.90, review 0.70. The model and thresholds are visible in the admin screen and the WP-CLI status command.

## Decisions

| Source | Score | Live mode result |
|---|---|---|
| Comment | >= spam threshold | WordPress Spam queue (`comment_approved = spam`) |
| Comment | >= review threshold and < spam threshold | Pending moderation (`comment_approved = 0`) |
| Comment | < review threshold | Approved normally |
| Form message | >= spam threshold | Blocked before delivery |
| Form message | >= review threshold and < spam threshold | Logged in Quarantine and still delivered, so a real enquiry is not lost |
| Any | Test mode | Classified and logged only; nothing is blocked or held |

Allowlisted senders skip all other checks and are never logged. WordPress users who can `moderate_comments` are skipped for comments by default (`bd_spam_skip_privileged` filter can change this).

## Integrations

- WordPress comments: `comment_form_after_fields`, `comment_form_logged_in_after`, `preprocess_comment`, `pre_comment_approved`, `comment_post`, `transition_comment_status`. The plugin adds `bdsp_hp_field`, `bdsp_ts` and a timing script; it does not replace the theme comment form.
- Contact Form 7: `wpcf7_form_elements` (adds fields) and `wpcf7_spam` (blocks spam, adds a CF7 spam log entry when the submission object supports it).
- WPForms: `wpforms_process` (sets a form header error, disables all emails for the blocked entry).
- Elementor Pro Forms: `elementor_pro/forms/validation` (adds an error message and field error).
- Jetpack Contact Form: `jetpack_contact_form_html` and `jetpack_contact_form_is_spam`.
- Custom forms: call `bd_spam_check_form($payload)` before processing, or print `[bd_spam_fields]` inside the form. `bd_spam_form_fields()` returns the hidden inputs and script. Form field names and email/author extraction are shared through `bd_spam_extract_fields()`.

The admin dashboard shows which integrations are detected. On a site without the external form plugin, the hook callbacks are tested with fake submission objects; they are not a substitute for a live Elementor/CF7/Jetpack/WPForms installation test.

## Admin, REST and WP-CLI

- Admin menu: under Blank Desk when `blank-desk-core` provides its menu, otherwise `blank-desk-antispam` top-level. Capability `manage_options`. Tabs: Dashboard, Quarantine, Settings, Tools. The Tools tab classifies a sample without saving or training.
- REST namespace `blank-desk/v1`, permission `manage_options`:
  - `GET /spam` status, stats, model and integration detection
  - `GET /spam/quarantine` paginated quarantine rows and counts
  - `POST /spam/quarantine/<id>/feedback` body `feedback=spam|ham|delete`
  - `POST /spam/classify` side-effect-free preview
- WP-CLI: `wp bd-spam status`, `wp bd-spam check "<text>"`, `wp bd-spam reset-model`, `wp bd-spam purge`.
- Admin POST handler: `admin_post_bd_spam_action`, nonce `bd_spam_action`, actions `save_settings`, `review`, `bulk`, `reset_model`, `purge`.

Settings options: master switch, protect comments, protect forms, mode `live|test`, spam threshold, review threshold, rate limit per window (default 8 per 600 seconds), retention days (default 30). The plugin schedules no WP-Cron events; purge is throttled in `admin_init` and can also be run from WP-CLI or the admin Tools tab.

## Data and privacy

- Table `{$wpdb->prefix}bd_spam_log`: one row per caught comment or form message. Columns: source, source_ref, form_ref, verdict, status (`new|spam|ham|trash`), score, reasons JSON, author, email, excerpt (1500 characters), HMAC IP hash, learned flag and timestamps. Full comment and form content stays in its source; the form message itself is not stored.
- Table `{$wpdb->prefix}bd_spam_tokens`: token, spam count and ham count. Counts are capped per training step; `uninstall.php` drops both tables, options, transients and comment meta.
- Comment meta: `bd_spam_verdict`, `bd_spam_score`, `bd_spam_log_id`.
- Options: `bd_spam_settings`, `bd_spam_blocklist`, `bd_spam_allowlist`, `bd_spam_stats`, `bd_spam_model`, `bd_spam_salt`, `bd_spam_last_purge`.
- Raw IP addresses are never stored. `bd_spam_ip_hash()` uses a keyed HMAC-SHA256 with the site salt option; blocklist and allowlist IP entries store only that hash. A keyed hash is pseudonymous, not fully anonymous.
- Quarantine rows are deleted after the retention window. Uninstall removes all plugin data.

## Feedback learning

- Admin or REST review decisions call `bd_spam_admin_review()`; `spam` or `ham` trains once per decision change and sets the learned flag. Repeated identical reviews do not retrain.
- Normal WordPress moderation changes train the model when a comment changes status: spam status trains spam, approval from unapproved trains ham.
- A human review of a comment-held row also changes the WordPress comment status (`spam` or `approve`), so both the log row and the comment stay consistent. The learned flag prevents double training from the transition hook.
- `bd_spam_training_text()` prefers live comment author and content, otherwise the log excerpt and author.

## Hooks and filters

- `bd_spam_pre_verdict` (filter): return an array with `verdict` (`spam|hold|ham`), `score`, `reasons` to override the classifier; used by tests and custom rules.
- `bd_spam_skip_privileged` (filter): default true; skip comment checks for moderators.
- `bd_spam_checked` (action): fires after every check with the full result and input data.
- `bd_spam_block_message()` returns the visitor-facing block message; filter with `bd_spam_block_message` if needed by a theme.

## Pricing concept

The plugin is self-hosted and has no billing code, account server or cloud corpus. "Flexible pricing" from the Akismet description is represented here as a product and packaging idea: the plugin can be sold as its own zip with any price, and the README/readme state plainly that this build does not include a subscription, cloud service or Akismet's network-scale data. No payment provider is integrated.

## Tests

Focused live suite (snapshots and restores options, model, stats, logs, audit rows, comments, posts and transients):

```sh
docker compose -f docker-compose.yml --profile cli run --rm cli --allow-root \
  eval-file wp-content/plugins/blank-desk-antispam/tests/live-antispam.php
```

The suite covers schema and seed corpus, preview and score behaviour, form allow/block/review/test mode, honeypot, timing, blocklists, allowlist, list sanitisation, hashed IP storage, rate limit, token training, feedback and review decisions, retention, comment spam/hold flows, comment meta and log linking, transition training, privileged skip, comment filter guards, fake CF7/WPForms/Elementor/Jetpack submissions, REST routes and permissions, admin screen rendering and menu hooks, CLI command loading, no plugin cron events, and cleanup of all test data. It does not install or exercise the external form plugins or a browser.

## Install notes

The plugin is installed in `plugins/blank-desk-antispam/` in the package and in the Eclectic Edition site copies. Activation creates the tables and seeds the model. When replacing Akismet, deactivate Akismet first (do not delete it if rollback is wanted); no Akismet options or data are migrated.
