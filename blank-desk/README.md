# Blank Desk plugins

## Core plugins
- blank-desk-core: shared admin UI, directory, and helpers.
- blank-desk-readers: reader accounts, access, paywall, metered reads, first-click-free, referral, engagement signals, coupons.
- blank-desk-editorial: stories, issues, workflow, templates, auto-tagging, plagiarism checks, feature flags, funnel analytics.
- blank-desk-automation: REST API, commands, jobs, webhooks, AI command endpoint.
- blank-desk-newsletter: newsletter signup, campaigns, digests.
- blank-desk-distribution: social distribution and intake.
- blank-desk-newsdesk: news intake and desk tools.
- blank-desk-media: podcast and media.
- blank-desk-presentations: front-page presentations.
- blank-desk-blocks: block editor screens.
- blank-desk-market: market and ads slots.
- blank-desk-guard: security guard.
- blank-desk-statdesk: statistics.
- blank-desk-compat: compatibility helpers.
- blank-desk-consent: cookie consent.
- blank-desk-ui: shared UI preferences.
- blank-desk-ads: advertising slots.
- blank-desk-puzzles: (deferred) puzzles.
- blank-desk-donations: donations.

## New features (default off via feature flags)
- referral: reader invites reader; credit grants temporary paid access.
- first-click-free: crawlers and first N reads see full story.
- engagement: win-back, churn scoring, send-time, digest, personal feed, recommendations.
- coupons: promo codes at checkout.
- templates: story templates.
- autotag: auto-tagging and topic extraction.
- plagiarism: duplicate content and image detection.
- flags: feature flags and gradual rollout.
- funnel: signup-to-paid funnel analytics.

Enable a feature by setting its flag in `bd_feature_flags` (percent 100, enabled true). Referral and first-click-free are on by default.

## Security
- Human editors use cookie auth and `manage_options` / `edit_posts` capabilities.
- AI by command: `/blank-desk/v1/ai/{command}` and `/commands/execute` require `bd_rest_can_write` (signed-in editor or service membership).
- Webhooks: `/blank-desk/v1/webhooks/{provider}` is public but verifies provider signatures internally before acting.
- Admin handlers check `current_user_can('manage_options')` and nonces.