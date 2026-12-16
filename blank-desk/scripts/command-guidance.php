<?php
/**
 * Curated DO and DON'T rules for every Blank Desk command.
 * Used by scripts/generate-command-docs.php to build docs/command-do-dont.md.
 * No WordPress dependency.
 */
declare(strict_types=1);

/** @return array{0:string,1:string} */
function bd_command_guidance(string $name, array $command): array {
    $specific = [
        'approve-ai-job' => [
            'Check the role, skill, policy result and before/after diff. Use a human approver who did not submit the job.',
            'Do not self-approve, mass-approve or approve a job with policy reasons left unresolved.',
        ],
        'reject-ai-job' => [
            'Give the exact job_id and a clear reason. Check that the job is still awaiting approval.',
            'Do not reject a done job, hide the reason or reuse reject as a retry.',
        ],
        'approve-placement' => [
            'Read list-ad-placements, check the creative and terms, then approve the exact id.',
            'Do not approve your own proposal, approve a rejected placement or skip the operator check.',
        ],
        'reject-placement' => [
            'Read list-ad-placements, confirm the id and record the reason.',
            'Do not reject without a reason or try to approve a rejected placement later.',
        ],
        'approve-story' => [
            'Check the story status, required locales, review decision, evidence and current revision before approval.',
            'Do not approve held, rejected, unverified or stale work, and do not approve your own job.',
        ],
        'publish-story' => [
            'Confirm the story is approved at the expected revision, the target is permitted and publication is not paused. Read the result after publish.',
            'Do not publish a draft, held or rejected story, bypass pause, or retry without checking if publish already ran.',
        ],
        'create-draft' => [
            'Use the edition, language and section from get-editions. Save a clean draft with sources and attribution.',
            'Do not publish, invent facts, add a human author name, or create a duplicate of an existing story.',
        ],
        'propose-revision' => [
            'Read the latest revision first. Propose changes from verified evidence and state the expected revision.',
            'Do not overwrite newer editor changes, hide a correction, or put review notes in the public body.',
        ],
        'bulk-approve' => [
            'Read the plan, verify every story is eligible and keep the returned job_id and digest for a human.',
            'Do not treat a plan as an approval, edit the digest, or batch stories without checking each one.',
        ],
        'bulk-publish' => [
            'Read the plan, confirm every story is approved and not paused, and keep the job_id and digest for a human.',
            'Do not treat a plan as a publish, edit the digest, or include held, rejected or stale stories.',
        ],
        'execute-plan' => [
            'Preview with dry_run=true, use the exact saved job_id and digest from a human-approved plan, then confirm=true.',
            'Do not change the digest, run an unapproved plan, or call it twice after a timeout before checking the result.',
        ],
        'bulk-move-section' => [
            'Check the ids, target section and current desk rules with dry_run=true first.',
            'Do not move a story across desk or language limits without checking the edition rules.',
        ],
        'cancel-job' => [
            'Read the job state and id. Cancel only the exact queued, running or failed item requested.',
            'Do not cancel a job without checking it, or assume cancel removes side effects already completed.',
        ],
        'retry-job' => [
            'Read the job error and fix the cause before retrying. Retry only the failed, refused or cancelled item.',
            'Do not retry blindly, change the payload silently, or loop retries without a new reason.',
        ],
        'cancel-popup' => [
            'Read list-popup-queue, then cancel the exact popup_id or the active request for one story_id.',
            'Do not cancel a popup for the wrong story or cancel a live popup without checking the queue.',
        ],
        'clear-story-importance' => [
            'Preview with dry_run=true, confirm the story_id, keep a note of the old record, then confirm=true.',
            'Do not clear importance without confirm=true, without a human decision, or for a bulk set of stories.',
        ],
        'consent-purge' => [
            'Read consent-status, preview with dry_run=true, confirm the retention cutoff, then confirm=true.',
            'Do not purge inside the retention window, without confirm=true, or without a backup if policy requires one.',
        ],
        'consent-settings-save' => [
            'Preview with dry_run=true and use approved legal text for each category.',
            'Do not change consent wording to trick readers or disable a required category without owner approval.',
        ],
        'create-redirect' => [
            'Read list-redirects, check the old path and new path, and preview with dry_run=true.',
            'Do not create a loop, duplicate a from_path, or shadow a live story route.',
        ],
        'draft-newsletter' => [
            'Use published verified stories and approved copy. Draft only; check newsletter-status first.',
            'Do not send, schedule without approval, or include unpublished or unverified claims.',
        ],
        'grid-apply' => [
            'Read grid-worksheet, preview with draft=true or dry_run=true, give a short note and save a new version.',
            'Do not use filler or unpublished stories, skip the note, or overwrite a newer grid without reading it.',
        ],
        'grid-restore' => [
            'Read list-layout-versions or the grid history, confirm the exact version, and restore as a new version.',
            'Do not restore over a newer layout without checking it or assume the old version is current.',
        ],
        'grid-create' => [
            'Check grid-list first, choose a clear key and title, and preview with dry_run=true.',
            'Do not create a duplicate key or use a key that belongs to another surface.',
        ],
        'grid-plan' => [
            'Read grid-worksheet first, keep cells and overlaps valid, and return the plan only.',
            'Do not assume the plan is applied or include unpublished or held stories.',
        ],
        'grid-autoplan' => [
            'Give a short brief with top_story, section, story_count and ad_cells; check the returned plan.',
            'Do not treat the plan as a save or force a story that is not published.',
        ],
        'plan-front-page' => [
            'Check the story list and desk rules. Use the plan result to choose eligible stories.',
            'Do not treat the plan as a front-page write or include filler.',
        ],
        'headline-ab' => [
            'Use A/B results as evidence for wording changes, and keep variants factually equal.',
            'Do not change facts in a variant to win a test or call a small sample conclusive.',
        ],
        'list-revisions' => [
            'Read the revision list before any edit or correction. Use the exact story_id and revision.',
            'Do not edit against a stale revision or assume the newest row is already approved.',
        ],
        'list-popup-queue' => [
            'Read pending and history rows to avoid duplicate popup requests.',
            'Do not treat a queued popup as approved or published.',
        ],
        'preview-popup' => [
            'Use the preview to check the card text and target before request-popup.',
            'Do not treat a preview as a queue request or publish a popup from it.',
        ],
        'request-popup' => [
            'Confirm the story is published and eligible, read get-popup-settings, then request for editor approval.',
            'Do not request a popup for draft, held or unverified copy, and do not auto-approve it.',
        ],
        'save-popup-settings' => [
            'Read get-popup-settings, check global and per-desk effect, and preview with dry_run=true.',
            'Do not overwrite per-desk rules with global defaults without checking impact.',
        ],
        'set-story-importance' => [
            'Use verified evidence and reasons. Preview partial input with dry_run=true.',
            'Do not inflate score or popup flags to push a story onto the front page.',
        ],
        'save-global-front-page' => [
            'Read get-global-front-page and the story list first; use published story IDs only; preview with dry_run=true.',
            'Do not include drafts, held stories or filler, and do not overwrite a newer layout without checking it.',
        ],
        'save-newspaper-layout' => [
            'Read get-newspaper-layout and list-layout-versions first; preview with dry_run=true.',
            'Do not remove pages, ads or articles without operator intent or overwrite a newer edition.',
        ],
        'save-presentation' => [
            'Read get-presentations for the exact edition and language first; preview with dry_run=true.',
            'Do not change settings for the wrong desk or language, or overwrite a newer edit blindly.',
        ],
        'save-blocks-settings' => [
            'Read blocks-status and preview with dry_run=true. Change only the requested look or block.',
            'Do not disable a block without checking the front page or overwrite unrelated settings.',
        ],
        'save-editions' => [
            'Read get-editions first, keep all active desk languages, and preview with dry_run=true.',
            'Do not remove a desk or language used by published stories without owner approval.',
        ],
        'save-series' => [
            'Read list-series first, use a unique slug and check order with dry_run=true.',
            'Do not merge two series or change a slug that has live links without a redirect plan.',
        ],
        'save-ai-role' => [
            'Read get-ai-role first. Keep least-privilege commands, unlimited daily default (0 = no cap) and publish_forbidden true unless the owner approves.',
            'Do not widen to * commands, add a daily cap, turn off approvals or add an unapproved capability.',
        ],
        'save-ai-skill' => [
            'Read get-ai-skill first. Bind to the correct role, keep the command list narrow and set the prompt version.',
            'Do not bind a skill to the wrong role, widen commands, or disable the audit path.',
        ],
        'sync-ai-skills' => [
            'Sync from versioned skill files and the role map. Check created, updated and invalid counts.',
            'Do not paste unreviewed prompts, drop active skills silently, or bypass the version check.',
        ],
        'submit-ai-job' => [
            'Use an active role, skill version and allowed target_command. Add a stable idempotency key and poll the job.',
            'Do not mark a job done before polling, auto-approve level B/C work, or retry with a new key after a timeout.',
        ],
        'queue-post' => [
            'Confirm the story is published and approved, match the post to the story facts and link it. Check the job after queueing.',
            'Do not queue for drafts, held stories or rumours, and do not duplicate a post.',
        ],
        'queue-newsletter' => [
            'Confirm the campaign is drafted and approved and the desk and language are right.',
            'Do not send directly, queue an unapproved campaign, or duplicate the queue row.',
        ],
        'queue-morning-mail' => [
            'Confirm the feature is on, the list is approved and the campaign is ready.',
            'Do not queue when the feature is off or send without human approval.',
        ],
        'queue-media-upload' => [
            'Check media rights, credit and metadata first, then queue the exact attachment. Read the job result.',
            'Do not upload unlicensed files or send bytes through the command.',
        ],
        'queue-youtube-upload' => [
            'Check rights, consent and title first. Queue a private upload only.',
            'Do not make an upload public, queue an unlicensed video or queue the same file twice.',
        ],
        'queue-transactional-mail' => [
            'Confirm the recipient, template and purpose. Use staging or test addresses for tests and check the mail log.',
            'Do not email real readers during tests, send secrets, or queue duplicate messages.',
        ],
        'media-rights-set' => [
            'Read media-status, verify the licence and evidence, set the exact attachment rights and record the licence.',
            'Do not change rights without evidence, mark unlicensed media as approved, or strip credits.',
        ],
        'propose-paywall' => [
            'Check the story value, reader rules and desk policy. Propose only; keep the decision for a human.',
            'Do not change reader status directly or propose a paywall that breaks the free-news policy.',
        ],
        'propose-placement' => [
            'Check the slot, creative and terms, then create a proposal that waits for operator approval.',
            'Do not approve your own proposal, place a creative directly or bypass the approval step.',
        ],
        'reader-set-status' => [
            'Verify the reader, reason and entitlement path before a change. Use dry_run=true first.',
            'Do not guess a paid/free status, expose personal data or change billing without a record.',
        ],
        'replay-delivery' => [
            'Read the failed delivery and endpoint, confirm the payload is still correct, then pass confirm=true.',
            'Do not replay without confirm=true, replay in a loop or resend a delivery that already succeeded.',
        ],
        'restore-layout-version' => [
            'List versions, confirm the edition and version, preview with dry_run=true, then use confirm=true.',
            'Do not restore an old layout over newer work without checking it or without confirm=true.',
        ],
        'run-migration' => [
            'Read migration-status and list-compat-runs, preview rows with dry_run=true, then confirm=true with a backup.',
            'Do not migrate bad rows, overwrite an old_id already in stories, or run without confirm=true.',
        ],
        'run-newsdesk' => [
            'Preview with dry_run=true, check the day, daily quota and publish lock before starting one run.',
            'Do not bypass the quota or lock, run duplicate workers, or force publish held stories.',
        ],
        'set-plugin-state' => [
            'Preview with dry_run=true, check plugin dependencies and take a backup, then confirm=true with approval.',
            'Do not deactivate core, security, automation or MCP plugins on a live site without the owner.',
        ],
        'seo-settings-save' => [
            'Read seo-status and current settings, check the canonical base and hreflang, then preview with dry_run=true.',
            'Do not create duplicate canonical settings, break live URL pairs or turn off draft noindex by accident.',
        ],
        'trigger-backup' => [
            'Preview with dry_run=true, check lock and disk space, then confirm=true and verify the new backup row.',
            'Do not start a second backup while locked, skip confirm=true, or assume a failed row is a backup.',
        ],
        'statdesk-refresh' => [
            'Check site load and current status, run once and read the refreshed totals.',
            'Do not run this in a tight loop or use it to invent traffic numbers.',
        ],
        'market-refresh' => [
            'Run during low load, then read market-status to confirm the cache refresh.',
            'Do not loop refreshes or treat cached data as live guaranteed prices.',
        ],
        'wire-refresh' => [
            'Run during low load, then read wire-status to confirm the refresh time.',
            'Do not loop refreshes or claim remote data updated when no call was made.',
        ],
        'comment-queue' => [
            'Read the moderation queue only. Apply one clear rule to all commenters and report risky items to a human.',
            'Do not expose reader private data, delete comments from this read-only command, or retaliate against criticism.',
        ],
        'search-stories' => [
            'Use exact terms and filters; cite story IDs, titles and dates in the answer.',
            'Do not treat a search snippet as full verification or copy personal data.',
        ],
        'editorial-queue' => [
            'Read the queue for the current status and count before claiming or reviewing work.',
            'Do not assume a queued item is approved or ready to publish.',
        ],
        'desk-directory' => [
            'Read the desk list before routing, publishing or editing desk rules.',
            'Do not invent a desk code or assume a city and a desk are always the same.',
        ],
        'get-editions' => [
            'Read the edition registry before choosing a desk, language or section.',
            'Do not hard-code a desk or language list from memory.',
        ],
        'site-status' => [
            'Use this first as a health check before an AI Desk or plugin operation.',
            'Do not treat a status read as proof a write will pass permission checks.',
        ],
        'security-status' => [
            'Read status and report missing controls clearly to the owner.',
            'Do not weaken security settings, reveal keys, or probe beyond the reported status.',
        ],
        'list-plugins' => [
            'Read plugin state before considering a plugin-state change.',
            'Do not deactivate a plugin from a read result or assume a plugin is safe because it is active.',
        ],
        'get-ai-audit' => [
            'Use filters and a small limit; report IDs, states and reason codes.',
            'Do not dump secrets, private payloads or personal data from audit rows.',
        ],
        'audit-tail' => [
            'Read recent audit rows to confirm what a command did.',
            'Do not treat an audit read as a substitute for the command result or expose sensitive fields.',
        ],
        'list-privacy-requests' => [
            'Read masked records only and keep the purpose narrow.',
            'Do not expose e-mail addresses, tokens or request details beyond the operator need.',
        ],
        'login-log' => [
            'Read counts and recent rows without plain login names or passwords.',
            'Do not publish or copy login data or use it to profile readers.',
        ],
        'mail-status' => [
            'Read delivery counts and masked rows to diagnose mail problems.',
            'Do not expose full e-mail addresses, message bodies or credentials.',
        ],
        'readers-summary' => [
            'Read aggregate reader totals for reporting; state the time window.',
            'Do not expose individual reader records, payment data or secrets.',
        ],
        'dunning-status' => [
            'Read failed-renewal counts and due retries for support planning.',
            'Do not expose e-mail addresses or take payment action from this read.',
        ],
        'list-referrals' => [
            'Read aggregate referral totals and user ids only.',
            'Do not expose referral codes, links or private user data.',
        ],
        'list-memberships' => [
            'Read memberships to check desk roles and languages.',
            'Do not use membership data for public copy or change roles from this read.',
        ],
        'list-webhooks' => [
            'Read endpoint names, events and active state without secret values.',
            'Do not ask for or print webhook secrets, or assume an active endpoint is healthy.',
        ],
        'site-stats' => [
            'Read aggregate figures and report the date range and metric definition.',
            'Do not expose personal data, guess missing values or claim causation from totals.',
        ],
        'activity-tail' => [
            'Read recent activity rows and per-event totals for diagnosis.',
            'Do not expose private user data or treat activity as proof of editorial approval.',
        ],
    ];

    if (isset($specific[$name])) return $specific[$name];

    $kind = strtolower((string)($command['kind'] ?? 'read'));
    $desc = trim((string)($command['description'] ?? ''));
    $desc = rtrim($desc, '.');
    $ability = (string)($command['ability'] ?? '');

    if ($kind === 'plan') {
        return [
            "Read the current state first, run `$name` to create a plan, and keep the returned IDs and digest for a human decision.",
            'Do not treat a plan as a completed change, edit the plan locally, or execute it without approval.',
        ];
    }
    if ($kind === 'destructive') {
        return [
            "Preview `$name` with dry_run=true, confirm the exact target, keep a backup or rollback path, then call with confirm=true after human approval.",
            'Do not call without confirm=true, batch unrelated targets, or run on a live site without operator approval.',
        ];
    }
    if ($kind === 'read') {
        $privateAbilities = ['readers:read', 'users:read', 'activity:read', 'audit:read', 'ai:read', 'consent:read', 'stats:read', 'newsletter:read', 'mail:read'];
        $isPrivate = in_array($ability, $privateAbilities, true)
            || str_contains($name, 'privacy') || str_contains($name, 'audit')
            || str_contains($name, 'log') || str_contains($name, 'membership')
            || str_contains($name, 'referral');
        if ($isPrivate) {
            return [
                "Use `$name` to read only the needed fields; report IDs and totals, not private records.",
                'Do not expose e-mail addresses, IP addresses, tokens, keys or private reader data, and do not treat a read as approval.',
            ];
        }
        return [
            'Read first: use `' . $name . '` to ' . lcfirst($desc) . '. Cite returned IDs and filters.',
            'Do not treat a read result as a write or approval, and do not copy secrets or private data.',
        ];
    }
    return [
        "Preview `$name` with dry_run=true, check the exact IDs and inputs for: " . lcfirst($desc) . ', then read the result and audit row.',
        'Do not retry blindly, batch unrelated targets, skip human approval for risky work, or use it when a read answers the question.',
    ];
}
