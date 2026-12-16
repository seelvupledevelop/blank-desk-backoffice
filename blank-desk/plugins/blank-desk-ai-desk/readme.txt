=== Blank Desk AI Desk ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

WordPress side of Hermes AI workers: role registry, skill registry, task queue, human approval flow, policy check, audit log and signed Hermes bridge.

== Description ==
AI Desk does not run AI. Hermes reads the story, thinks, and sends a job. WordPress keeps the rules and the record:

* Role registry: role key, label, level (A, B, C), desk, explicit professional allowed commands (no * on seeded roles), limits (max stories per day, 0 = unlimited; languages; dry-run only; publish forbidden), active flag, policy version.
* Skill registry: skill key, name, description, role binding, allowed commands, prompt version, source (hermes or local), active flag. Hermes owns the prompt text; WordPress stores the rule side.
* Task queue: jobs from Hermes or a command, with state queued, running, awaiting_approval, done, rejected, failed or blocked. One job per idempotency key.
* Approval flow: level B/C jobs and dangerous commands wait for a human. The editor sees the role, skill, policy result and a before -> after diff, then Approves and runs or Rejects.
* Policy check: blocks a job when the role or skill does not allow the command, the skill version or policy version is stale, the language or desk is outside the role scope, the role is over its daily limit, dry-run only is broken, or publish is forbidden. No AI role can publish without approval, at any level.
* Audit log: append-only rows for AI actions, approvals, rejections and blocks: actor, role, skill, job, story, command, input hash and JSON, output JSON, state, approver and reason.
* Hermes bridge: signed webhook POST, job polling and read-only role and skill lists.

== Capabilities ==
* bd_manage_ai_desk: roles, skills and settings. Granted to administrator.
* bd_approve_ai: approve or reject jobs. Granted to administrator and editor, and to desk chief/section editor memberships.
* bd_view_ai_audit: read and export the audit log. Granted to administrator and editor.

== Tables ==
* bd_ai_roles: one row per role, unique role_key.
* bd_ai_skills: one row per skill, unique skill_key.
* bd_ai_jobs: one row per job, unique idempotency_key when set.
* bd_ai_audit: append-only log.

== REST (namespace blank-desk/v1) ==
* POST /ai-desk/webhook: signed Hermes submit. Header x-signature is HMAC-SHA256 of the raw body (optional sha256= prefix). Optional x-timestamp within 300 seconds. Secret: option bd_ai_webhook_secret, then bd_webhook_secret_ai, bd_webhook_secret_hermes, bd_webhook_secret. A repeated body hash returns replay=true.
* GET /ai-desk/jobs/{id}: job state for Hermes polling.
* GET /ai-desk/roles: active roles and levels, read only.
* GET /ai-desk/skills: active skills and versions, read only.

== Commands (when blank-desk-automation is active) ==
list-ai-roles, get-ai-role, save-ai-role, list-ai-skills, get-ai-skill, save-ai-skill, sync-ai-skills, list-ai-jobs, get-ai-job, submit-ai-job, approve-ai-job, reject-ai-job, get-ai-audit.

Guard scopes: ai:read, ai:write, ai:approve.

== Hooks ==
* Actions: bd_ai_role_saved, bd_ai_skill_saved, bd_ai_roles_seeded, bd_ai_job_submitted, bd_ai_job_awaiting_approval, bd_ai_job_blocked, bd_ai_job_approved, bd_ai_job_rejected, bd_ai_job_state.
* Outbound webhook event: ai.job_updated.
* Filter: bd_events_manifest (adds the AI Desk inbound webhook).

== Works alone ==
The plugin has no required sibling plugin. Roles, skills, queue, approvals, audit, policy check and screens work alone. Commands join the registry when blank-desk-automation is active; approving a job runs its command through the automation command runner. Guard scopes are used when blank-desk-guard is active.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-ai-desk/tests/live-ai-desk.php --allow-root
