#!/bin/sh
set -eu
# Run inside cli container: wp plugin activate blank-desk-core blank-desk-editorial blank-desk-automation blank-desk-seo blank-desk-readers blank-desk-ads blank-desk-distribution blank-desk-media blank-desk-guard blank-desk-compat blank-desk-activity blank-desk-users blank-desk-newsletter blank-desk-mail blank-desk-consent blank-desk-statdesk blank-desk-scheduler blank-desk-presentations blank-desk-grid blank-desk-backup blank-desk-market blank-desk-wire blank-desk-series blank-desk-blocks blank-desk-newsdesk blank-desk-mcp blank-desk-antispam blank-desk-ad-tracker-notice blank-desk-story-importance blank-desk-ai-desk blank-desk-breaking-popup
# wp option update bd_editions from editions-manifest.json via a small PHP loader; flush rewrites once.
# Fresh install: do NOT import ../blank.sql.gz. Migration: use docs/operator-runbook.md dry-run first.
 echo 'See docs/operator-runbook.md'
