# Plan: 25 feature plugins

Each feature becomes one plugin. Each plugin has settings with clear values, a small admin screen, and a live test. Plugins reuse shared helpers (bd_audit, bd_mail_send, bd_queue_job, bd_reader_access).

## Revenue and growth
1. Referral (reader invites reader) — plugin blank-desk-referral. Settings: reward_days (default 30), max_referrals (default 10). UX: share link on account page; invitee gets a welcome banner. Reuse: user meta + bd_audit.
2. Win-back and re-engagement — plugin blank-desk-winback. Settings: inactive_days (default 30), max_sends (default 3), channel (email/sms). UX: cron queues win-back mail; admin shows recovered count. Reuse: bd_jobs, bd_mail_send.
3. Reader-to-reader single-article gifting — plugin blank-desk-gifts. Settings: gift_expiry_days (default 14), max_gifts_per_month (default 5). UX: "Gift this article" button; recipient redeems by link. Reuse: tokens + bd_newsletter.
4. Tip jar per article — plugin blank-desk-tips. Settings: min_tip (default 1), suggested_tips (default 2,5,10). UX: tip button under story; Stripe checkout. Reuse: billing helpers.
5. Coupon and promo codes — plugin blank-desk-coupons. Settings: code, percent_off, amount_off, expires_at, max_uses. UX: coupon field at checkout. Reuse: entitlements.
6. Family and office plans (shared seats) — plugin blank-desk-seats. Settings: seats (default 3), seat_price_delta. UX: invite seat holders by email. Reuse: user meta + memberships.
7. Annual plan discount — plugin blank-desk-annual. Settings: annual_discount_percent (default 20). UX: toggle monthly/annual on pricing. Reuse: billing.
8. Sponsored content and native ads — plugin blank-desk-sponsored. Settings: label_text (default "Sponsored"), disclosure_required (default on). UX: sponsored badge on story; admin marks a story sponsored. Reuse: ads placements.
9. SMS and WhatsApp breaking alerts — plugin blank-desk-alerts. Settings: provider (twilio/whatsapp), rate_limit_per_hour (default 3). UX: admin sends alert; subscriber opts in. Reuse: bd_jobs, opt-in meta.

## Engagement and personalization
10. Personalized homepage and feed — plugin blank-desk-personal. Settings: recency_weight (default 0.4), topic_weight (default 0.6), items (default 12). UX: "For you" block on home. Reuse: reading history.
11. Recommendation engine from reading history — plugin blank-desk-reco. Settings: min_reads (default 3), max_items (default 6). UX: "You may also like" under story. Reuse: stats + tags.
12. Personalized email digest by reading history — plugin blank-desk-digest. Settings: frequency (daily/weekly), max_items (default 8). UX: cron builds digest per reader. Reuse: newsletter campaigns.
13. Story audio (text-to-speech) — plugin blank-desk-audio. Settings: voice (default alloy), speed (default 1.0), cache_days (default 30). UX: "Listen" button on story; audio player. Reuse: media uploads + jobs.
14. Crosswords and daily puzzles — plugin blank-desk-puzzles. Settings: puzzle_type (crossword/sudoku), daily_reset_hour (default 0). UX: daily puzzle page; streak tracking. Reuse: user meta + leaderboard.
15. Threaded comments and reactions — plugin blank-desk-threads. Settings: max_depth (default 3), allowed_reactions (default like,love). UX: reply + react on comments. Reuse: comments.
16. Churn prediction and risk scoring — plugin blank-desk-churn. Settings: risk_threshold (default 0.7), lookback_days (default 30). UX: admin list of at-risk readers with score. Reuse: stats + login log.
17. Send-time optimization per reader — plugin blank-desk-sendtime. Settings: default_hour (default 8), min_opens (default 5). UX: cron picks best hour per reader. Reuse: newsletter.
18. First-click-free / paywall bypass for crawlers — plugin blank-desk-firstclick. Settings: enabled (default on), free_count (default 3, range 1-10), crawler_only (default off). UX: admin toggle + number field; crawlers and first N reads see full story. Reuse: bd_story_body.

## Editorial and operations
19. Editorial calendar with drag-and-drop and SLAs — plugin blank-desk-calendar. Settings: sla_hours (default 48), view (week/month). UX: calendar screen with drag. Reuse: issues + placements.
20. Story templates — plugin blank-desk-templates. Settings: template list (JSON). UX: "New from template" on add story. Reuse: post meta.
21. Auto-tagging and topic extraction — plugin blank-desk-autotag. Settings: min_confidence (default 0.6), max_tags (default 8). UX: suggest tags on save; editor accepts. Reuse: tags + taxonomy.
22. Plagiarism and duplicate-image detection — plugin blank-desk-plagiarism. Settings: similarity_threshold (default 0.85), image_hash (default on). UX: warning on save if duplicate. Reuse: media + content hash.
23. Feature flags and gradual rollout — plugin blank-desk-flags. Settings: flag_name, percent (0-100), allow_list. UX: admin toggles; code checks bd_flag('name'). Reuse: options.
24. Funnel analytics from signup to paid — plugin blank-desk-funnel. Settings: steps (signup, verify, subscribe, pay), window_days (default 30). UX: funnel chart on dashboard. Reuse: stats + login log.

## Reusable plugin pattern
- One folder per feature under plugins/.
- One includes/<feature>.php with functions named bd_<feature>_*.
- One tests/live-<feature>.php with PASS/FAIL counts.
- One entry in suite.json.
- Sync to wordpress-plain after edits.
- Admin screen uses bd_admin_shell() where possible.
- Settings stored in options with clear defaults and clamping.
- All writes go through bd_audit.

## Readiness
- 24 of 25 features above are new plans (first-click-free already implemented). BD-504 remains blocked on provider credentials. All other plugins 100%.