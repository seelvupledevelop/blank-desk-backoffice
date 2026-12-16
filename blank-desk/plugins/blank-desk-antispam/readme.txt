=== Blank Desk Anti-Spam ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Automatic comment and contact form spam protection with a local self-learning classifier, a quarantine queue, blocklists and zero configuration.

== Description ==
Blank Desk Anti-Spam protects WordPress comments and contact forms without an API key, account or cloud service. Every check runs on this site.

Protection layers:
* Allowlist for trusted emails, domains and IP hashes.
* Honeypot field and minimum submit time on WordPress comments and supported forms.
* Blocklist for emails, domains, keywords and IP hashes.
* Per-sender rate limit.
* Local Naive Bayes classifier trained on a built-in multilingual spam corpus.
* Transparent clues: links, link shorteners, risky domains, promotional wording, capital letters, repeated characters, disposable email addresses, script-like browser signatures.

After each check:
* Comments at or above the spam threshold go to the WordPress Spam queue.
* Comments at or above the review threshold are held for moderation.
* Contact form messages at or above the spam threshold are blocked before email is sent.
* Mid-score form messages are logged in Quarantine for review but are still delivered, so a real enquiry is not lost.

Admin review:
* Quarantine screen lists caught items by status and source.
* Mark as spam, mark as not spam or delete a log entry.
* Review decisions train the local model. Moderation changes on the WordPress Comments screen also train it.
* Test console classifies sample text without saving or training.
* Settings screen controls the master switch, comment and form protection, live or test mode, thresholds, rate limit, retention and allow/block lists.

Integrations:
* WordPress comments (preprocess_comment, pre_comment_approved, comment transitions).
* Contact Form 7 (wpcf7_spam, wpcf7_form_elements).
* WPForms (wpforms_process).
* Elementor Pro Forms (elementor_pro/forms/validation).
* Jetpack Contact Form (jetpack_contact_form_is_spam, jetpack_contact_form_html).
* Custom forms: call bd_spam_check_form() or print [bd_spam_fields].

Admin REST routes (manage_options only), namespace blank-desk/v1:
* GET /spam
* GET /spam/quarantine
* POST /spam/quarantine/<id>/feedback
* POST /spam/classify

WP-CLI:
* wp bd-spam status
* wp bd-spam check "message text"
* wp bd-spam reset-model
* wp bd-spam purge

== Privacy ==
Raw IP addresses are never stored. A keyed one-way hash is kept for rate limits and IP lists. Quarantine rows are deleted after the retention period (default 30 days). No data is sent to any outside service. Uninstall removes tables, settings, logs and learned model data.

== Notes ==
This is a local replacement for the Akismet workflow. It does not use Akismet code or the Akismet cloud service, and it does not claim Akismet's network-scale corpus. Its accuracy comes from the built-in corpus plus feedback from this site.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-antispam/tests/live-antispam.php --allow-root
