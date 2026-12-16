# Blank Desk AI Desk (CortexDesk)

Plugin folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-ai-desk/`
Sale name: `Wordpress-AI-Desk--CortexDesk` ("AI Desk")
Version: 1.0.0
Requires: WordPress 6.5+, PHP 8.2+
Standalone: yes. It has no required sibling plugin file. It uses the Blank Desk
command registry when `blank-desk-automation` is active, Guard scopes when
`blank-desk-guard` is active, and neutral fallbacks on any other theme or setup.

## What it does

AI Desk does not run AI. Hermes reads the story, thinks, and sends a job.
WordPress keeps the rules and the record.

- **Role registry**: role key, label, level (A, B, C), desk, allowed commands,
  limits (max stories per day, languages, dry-run only, publish forbidden),
  active flag, policy version. 23 newsroom roles are seeded on a fresh desk.
  The default daily limit is unlimited (0 = no cap) for every role across all
  desks. Existing roles with a finite cap are upgraded to unlimited (0)
  automatically. Each seeded
  role has an explicit professional command allowlist from
  `hermes/ai-desk-map.json`; no seeded role uses `*`. The sync rejects unknown
  commands and `*`, and `bd_ai_upgrade_role_commands()` replaces old `*` or
  empty allowlists on seeded roles.
- **Skill registry**: skill key, name, description, role binding, allowed
  commands, prompt version, source (`hermes` or `local`), active flag. Hermes
  owns the prompt text; WordPress stores the rule side. Hermes sends its skill
  list with `sync-ai-skills`.
- **Task queue**: jobs from Hermes or a command. States: `queued`, `running`,
  `awaiting_approval`, `done`, `rejected`, `failed`, `blocked`. One job per
  idempotency key.
- **Approval flow**: level B/C jobs and dangerous commands wait for a human.
  The editor sees role, skill, policy result and a before -> after diff, then
  Approves and runs or Rejects.
- **Policy check**: blocks a job when the role or skill does not allow the
  command, the skill version or policy version is stale, the language is
  outside the role scope, the role is over its daily limit, dry-run only is
  broken, or publish is forbidden. No AI role can publish without approval, at
  any level.
- **Audit log**: append-only rows for AI actions, approvals, rejections and
  blocks: actor, role, skill, job, story, command, input hash and JSON, output
  JSON, state, approver and reason.
- **Hermes bridge**: signed webhook POST, job polling, read-only role and skill
  lists.

## Tables

- `bd_ai_roles` — one row per role, unique `role_key`.
- `bd_ai_skills` — one row per skill, unique `skill_key`.
- `bd_ai_jobs` — one row per job, unique `idempotency_key` when set.
- `bd_ai_audit` — append-only log.

Uninstall drops the four tables, options, cron event and custom caps. Define
`BD_AI_KEEP_DATA` true to keep the records.

## Capabilities

- `bd_manage_ai_desk` — roles, skills, settings. Granted to administrator.
- `bd_approve_ai` — approve or reject jobs. Granted to administrator and
  editor, and to chief/section editor memberships.
- `bd_view_ai_audit` — read and export the audit log. Granted to administrator
  and editor.

## REST routes (namespace `blank-desk/v1`)

- `POST /ai-desk/webhook` — Hermes submit. Header `x-signature` is
  HMAC-SHA256 of the raw body (lower hex, optional `sha256=` prefix). Optional
  `x-timestamp` must be within 300 seconds. Secret: option
  `bd_ai_webhook_secret`, then `bd_webhook_secret_ai`,
  `bd_webhook_secret_hermes`, `bd_webhook_secret`. A repeated body hash returns
  `replay=true`. A repeated idempotency key returns the first job.
- `GET /ai-desk/jobs/{id}` — job state for Hermes polling.
- `GET /ai-desk/roles` — active roles and levels, read only.
- `GET /ai-desk/skills` — active skills and versions, read only.

Webhook body example:

```json
{
  "action": "submit",
  "role": "headline-editor",
  "skill": "headline-draft",
  "skill_version": "3",
  "command": "set-story-importance",
  "params": { "story_id": 123, "tier": "important", "score": 72 },
  "idempotency_key": "hermes-123-headline-1"
}
```

## Commands

Join the shared command registry when `blank-desk-automation` is active:

| Command | Kind | Ability | What it does |
|---|---|---|---|
| `list-ai-roles` | read | `ai:read` | List roles. |
| `get-ai-role` | read | `ai:read` | Read one role. |
| `save-ai-role` | write | `ai:write` | Create or update a role. |
| `list-ai-skills` | read | `ai:read` | List skills. |
| `get-ai-skill` | read | `ai:read` | Read one skill. |
| `save-ai-skill` | write | `ai:write` | Create or update a skill. |
| `sync-ai-skills` | write | `ai:write` | Upsert a list of skills from Hermes. |
| `list-ai-jobs` | read | `ai:read` | List jobs with filters. |
| `get-ai-job` | read | `ai:read` | Read one job. |
| `submit-ai-job` | write | `ai:write` | Submit a job. Use `target_command` for the command to run. |
| `approve-ai-job` | write | `ai:approve` | Approve and run an awaiting job. |
| `reject-ai-job` | write | `ai:approve` | Reject an awaiting job. |
| `get-ai-audit` | read | `ai:read` | Read audit rows with filters. |

Guard scopes added: `ai:read`, `ai:write`, `ai:approve`.

## Hooks

- Actions: `bd_ai_role_saved`, `bd_ai_skill_saved`, `bd_ai_roles_seeded`,
  `bd_ai_job_submitted`, `bd_ai_job_awaiting_approval`, `bd_ai_job_blocked`,
  `bd_ai_job_approved`, `bd_ai_job_rejected`, `bd_ai_job_state`.
- Outbound webhook event: `ai.job_updated`.
- Filter: `bd_events_manifest` (adds the AI Desk inbound webhook).

## Files

- `blank-desk-ai-desk.php` — bootstrap and constants
- `src/Policy.php` — pure policy model (levels, dangerous commands, limits, skill checks)
- `includes/store.php` — tables, settings, caps, role and skill registries
- `includes/audit.php` — audit write/list/purge and retention cron
- `includes/policy.php` — WordPress wrapper for the policy model
- `includes/jobs.php` — queue, run, approve, reject, diff
- `includes/bridge.php` — REST routes, webhook signature and manifest
- `includes/commands.php` — Hermes/MCP command registrations
- `includes/admin.php` — Dashboard, Roles, Skills, Queue, Approvals, Audit, Settings
- `assets/admin.css` — neutral admin styles
- `tests/live-ai-desk.php` — live checks

## Check

```sh
wp eval-file wp-content/plugins/blank-desk-ai-desk/tests/live-ai-desk.php --allow-root
```
