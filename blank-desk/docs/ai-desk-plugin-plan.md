# AI Desk plugin family — build plan

Date: 2026-12-16
Status: Phases 1, 2 and 3 built. `blank-desk-story-importance` (PulseDesk),
`blank-desk-ai-desk` (CortexDesk) and `blank-desk-breaking-popup` (FlashDesk)
are in the plain suite, sellable library, Eclectic Edition and Hermes Setup.
Suite is 0.4.0; schema target is 10.

## 1. Goal

Add six plugins for AI newsroom worker roles. There is one main plugin and
five modules:

1. `blank-desk-ai-desk` — AI Desk core
2. `blank-desk-story-importance` — Story Importance
3. `blank-desk-breaking-popup` — Breaking Popup
4. `blank-desk-homepage-rank` — Homepage Ranking
5. `blank-desk-factcheck` — Fact Check
6. `blank-desk-corrections` — Corrections

The same six plugins live in three places:

| Target | Where | Rule |
|---|---|---|
| Plain Global suite | `Wordpress-Plain-Global/blank-desk-backoffice/blank-desk/plugins/` | Works with any theme. No theme files needed. |
| Sellable library | `Wordpress-Plain-Global/Plugin/Wordpress-Plugins/` | One product per plugin, with a fictional brand name. One folder and one zip each. |
| Eclectic Edition | `Eclectic-Edition/plugins/` and `../EclecticEdition-Hermes-Setup/plugins/` | Same plugin code, plus theme display and Hermes commands. |

Rule for all three: one code base. Do not fork. The plain suite is the source,
then sync the copies. The theme and Hermes setup only add thin integration.

Related notes:

- `docs/HERMES-IMPORTANCE-POPUP-FEATURE-MAP.md` — commands, webhooks, scoring,
  tables and worker roles.
- `docs/NEWS-UPDATE-POPUP-PLAN.md` — popup look, scope and rules.
- `blank-desk-backoffice/blank-desk/docs/hermes-command-map.md` — command map.
- `docs/ad-tracker-notice-plugin.md` — the standalone/fallback pattern to copy.

## 2. Product list and sellable names

Name rule: `Wordpress-<Descriptive-Name>--<Fantasy>`. Folder and zip use the
same name. The export script rewrites `Plugin Name:` and `Text Domain:`.

| Working plugin | Sellable name | Product name | Version at first release |
|---|---|---|---|
| `blank-desk-ai-desk` | `Wordpress-AI-Desk--CortexDesk` | AI Desk | 1.0.0 |
| `blank-desk-story-importance` | `Wordpress-Story-Importance--PulseDesk` | Story Importance | 1.0.0 |
| `blank-desk-breaking-popup` | `Wordpress-Breaking-Popup--FlashDesk` | Breaking Popup | 1.0.0 |
| `blank-desk-homepage-rank` | `Wordpress-Homepage-Ranking--PrimeDesk` | Homepage Ranking | 1.0.0 |
| `blank-desk-factcheck` | `Wordpress-Fact-Check--VerifyDesk` | Fact Check | 1.0.0 |
| `blank-desk-corrections` | `Wordpress-Corrections--MendDesk` | Corrections | 1.0.0 |

None of these fantasy names is used by the current 20 products.

### Standalone rule

Every plugin must work alone, with any theme:

- No required sibling plugin file. A missing sibling causes no error.
- Use a sibling plugin's data when it is active. Use a neutral fallback when it
  is not.
- Use theme CSS variables when present. Use a neutral card style when not.
- Each plugin has its own `readme.txt`, `uninstall.php`, and a sale copy with no
  `tests/` or `docs/` folder (DEC-001).
- Each plugin starts with its own settings screen under its own menu, and adds a
  sub-menu under **Blank Desk** when `blank-desk-core` is active.

## 3. Plugin specifications

### 3.1 `blank-desk-ai-desk` — AI Desk (`CortexDesk`)

The WordPress side of Hermes. It gives AI workers a safe path to read and change
newsroom data. It has seven modules.

**Module: Role registry**
- One record per AI worker role: key, label, level (A, B, C), desk (or `all`),
  allowed commands, limits (stories per day, languages, dry-run only, publish
  forbidden), active flag, policy version.
- Level A: runs automatically, writes audit. Level B: runs, then waits for a
  human approve. Level C: prepares a plan only, a human runs it.
- Screen: **AI Desk > Roles** — list, add, edit, deactivate. Capability:
  `bd_manage_ai_desk`.
- Storage: table `wp_bd_ai_roles`. Seed roles from the existing role list on
  first install, but keep them editable.

**Module: Skill registry**
- A skill is one AI procedure, for example `headline-draft` or
  `importance-classify`. Hermes owns the skill prompt and runs the AI.
  WordPress keeps the rule side: which role may use the skill, which commands
  the skill may call, and which prompt version is current.
- Fields: skill key, name, description, role key (empty means any role),
  allowed commands, prompt version, source (`hermes` or `local`), active flag,
  timestamps.
- Commands: `list-ai-skills`, `get-ai-skill`, `save-ai-skill`,
  `sync-ai-skills` (Hermes sends its skill list; WordPress upserts by skill key).
- Hermes sends `skill` and `skill_version` with each job. The policy check stops
  the job when the skill is missing, inactive, not allowed for the role, or the
  version is stale.
- Screen: **AI Desk > Skills** — list, add, edit, deactivate. Capability:
  `bd_manage_ai_desk`.
- Storage: table `wp_bd_ai_skills`.
- One source of truth: Hermes holds the prompt text, WordPress holds the
  binding and the version. Sync, never copy by hand.

**Module: Task queue**
- Receives jobs from Hermes or from an admin action.
- Fields: id, role, command, payload JSON, state, result JSON, idempotency key,
  requested by, timestamps.
- States: `queued`, `running`, `awaiting_approval`, `done`, `rejected`,
  `failed`, `blocked`.
- One job runs once per idempotency key. Retries stop at 3.
- Screen: **AI Desk > Queue** — filter by state, role, story.
- Storage: table `wp_bd_ai_jobs`.

**Module: Approval flow**
- Level B and C jobs stop at `awaiting_approval`.
- Screen: **AI Desk > Approvals** — shows the role, the story, the diff
  (before → after), and the policy result. Buttons: Approve, Reject, with an
  optional reason.
- Approve runs the stored change and logs who approved it. Reject closes the
  job and writes an audit record.
- Capability: `bd_approve_ai`. Give it to Chief editor and Section editor by
  default. Never to an AI role.
- Email or dashboard notice to approvers for breaking items (reuse
  `blank-desk-mail` when active).

**Module: Hermes bridge**
- REST namespace `blank-desk/v1`, routes:
  - `POST /ai-desk/webhook` — receive from Hermes. HMAC-SHA256 signature,
    timestamp check, body hash, idempotency key. Copy the `grid-webhook`
    pattern.
  - `GET /ai-desk/jobs/{id}` — job state, for Hermes polling.
  - `GET /ai-desk/roles` — active roles and levels, read only.
  - `GET /ai-desk/skills` — active skills and versions, read only.
- Commands join the existing command registry when `blank-desk-automation` is
  active, and the MCP tool list when `blank-desk-mcp` is active. Do not add a
  second write path.
- Webhook events out to Hermes: `story.published`, `story.updated`,
  `story.importance_changed`, `story.corrected`, `popup.requested`,
  `popup.shown`, `popup.dismissed`, `homepage.changed`.
- Commands in this plugin: `list-ai-roles`, `get-ai-role`, `save-ai-role`,
  `list-ai-skills`, `get-ai-skill`, `save-ai-skill`, `sync-ai-skills`,
  `list-ai-jobs`, `get-ai-job`, `submit-ai-job`, `approve-ai-job`,
  `reject-ai-job`, `get-ai-audit`.
- Guard scopes added: `ai:read`, `ai:write`, `ai:approve`.

**Module: Audit log**
- Append-only. One row for every AI action, approval, rejection and block.
- Fields: time, actor type (AI or human), role, story id, command, input JSON
  hash, input JSON, output JSON, state, approved by, reason.
- Screen: **AI Desk > Audit** — filter by role, story, date; export CSV. No edit
  or delete control. Delete only through retention setting.
- Capability: `bd_view_ai_audit`.
- Storage: table `wp_bd_ai_audit`.

**Module: Policy check**
- Runs before a job changes data. Blocks a job when:
  - the role level does not allow the command;
  - the role asks to publish, schedule, delete, or change a correction without
    approval;
  - the story or desk is outside the role scope;
  - the role is over its daily limit;
  - the role prompt or policy version is stale.
- Policy rules live in plugin settings and carry the Hermes editorial policy
  version stamp. The check is a filter: `bd_ai_policy_check`.
- A blocked job writes an audit row with state `blocked`.

**Screens:** AI Desk (dashboard), Roles, Queue, Approvals, Audit, Settings.
**Storage:** options `bd_ai_desk_settings`; tables above; one schema step.
**Theme:** no front-end output.

### 3.2 `blank-desk-story-importance` — Story Importance (`PulseDesk`)

- Stores one importance record per story: tier (`routine`, `notable`,
  `important`, `breaking`), score 0–100, reasons, evidence links,
  `popup_allowed`, `popup_priority`, `popup_expires_at`, `homepage_weight`,
  revision and updated time.
- Source of truth: table `wp_bd_story_importance`. Post meta holds a cache for
  fast theme reads.
- Admin box on the story edit screen: tier, score, reasons, popup flag, homepage
  weight, and a "Reset to automatic" button. Capability follows story edit.
- Commands: `get-story-importance`, `set-story-importance`,
  `list-important-stories`, `clear-story-importance`.
- Action `bd_importance_changed`; webhook event `story.importance_changed`.
- Helper `bd_importance_get( $story_id )` and filter
  `bd_importance_should_popup` for other plugins and themes.
- No front-end output of its own.

### 3.3 `blank-desk-breaking-popup` — Breaking Popup (`FlashDesk`)

- Front end: small bottom-right floating card, not modal. Shows desk label,
  headline, short lead and a "Read story" link. Close button, Escape, dismiss
  remembered per story on that device. Uses theme colours and fonts when
  present, neutral card style when not. Same card style as the Ad & Tracker
  Notice.
- Scope by default: matching local desk landing page and that desk's article
  pages, in the same language. Never on admin, REST, feeds, previews, 404,
  drafts or private stories, and never for another desk.
- Rules per desk: minimum tier, cooldown in minutes, quiet hours, expiry time,
  max popups per session.
- Editor approval: a popup request enters a pending queue. An editor approves
  or rejects it and sets the expiry. Optional setting: allow level A requests to
  show at once when tier is `breaking` and policy allows.
- Commands: `list-popup-queue`, `request-popup`, `cancel-popup`,
  `get-popup-settings`, `save-popup-settings`, `preview-popup`.
- Events: `popup.requested`, `popup.shown`, `popup.dismissed`.
- Storage: table `wp_bd_popup_queue`; per-desk options.
- Works alone with a story ID. Uses importance tier when that plugin is active.
- Screens: **Popup > Queue**, **Rules**, **History**.

### 3.4 `blank-desk-homepage-rank` — Homepage Ranking (`PrimeDesk`)

- Builds a ranked story list per desk and language from: importance score,
  freshness, human pins, section balance, language mix.
- Human controls: pin, unpin, override top five, lock order. Saved per desk.
- Commands: `get-homepage-ranking`, `save-homepage-plan`, `pin-story`,
  `unpin-story`.
- Event: `homepage.changed`.
- No output of its own. It gives helpers `bd_home_rank_list( $desk, $lang, $n )`
  and a read-only REST route `GET /wp-json/blank-desk/v1/homepage-plan`. The
  theme draws the list. Any theme can call the helper.
- Works alone from published stories, page views when `blank-desk-statdesk` is
  active, and pins. Uses importance score when that plugin is active.
- Screen: **Homepage Ranking** — drag to order, pin, lock, preview top five.

### 3.5 `blank-desk-factcheck` — Fact Check (`VerifyDesk`)

- Claim list per story: claim text, status (`unchecked`, `supported`,
  `contested`, `false`, `opinion`), sources list (title, link, type, date),
  reviewer note, reviewer, updated time.
- Neutral method fields: "what is known", "what is not known", "source view",
  "independent check". No loaded labels. Works for any country or dispute.
- Commands: `run-fact-check` (plan only), `save-claims-ledger`,
  `request-review`.
- Admin box on story edit and a **Fact Check** dashboard. Capability
  `bd_edit_factcheck`.
- Helper `bd_factcheck_get( $story_id )` and optional shortcode
  `[bd_factcheck]` so any theme can show the notes.
- Storage: table `wp_bd_factcheck_claims`.
- AI writes go through AI Desk approval when it is active; otherwise logged in
  its own small log.

### 3.6 `blank-desk-corrections` — Corrections (`MendDesk`)

- Compare the current revision with an earlier one and show changed text.
- Draft a correction note: short line, date, editor name, optional legal wording
  field that needs approval.
- Apply across all linked languages. Use the existing language link group when
  present. Fallback: editor picks the linked stories manually.
- Output: correction meta on the story; helper `bd_correction_note( $story_id )`;
  shortcode `[bd_correction]`; optional article footer hook when the theme
  supports it.
- Commands: `apply-correction`, `list-corrections`, `preview-correction`.
- Event: `story.corrected`.
- Reuse the corrections log of `blank-desk-editorial` when active. Do not
  create a second log with the same job.
- Legal wording is level B or C through AI Desk: a human approves before it goes
  live.
- Storage: post meta plus table `wp_bd_corrections` for history.

## 4. Plain Global suite changes (the upgrade)

All paths below are inside `Wordpress-Plain-Global/blank-desk-backoffice/`.

1. Add the six plugin folders to `blank-desk/plugins/`. Copy the
   `blank-desk-ad-tracker-notice` structure: bootstrap file, `includes/`,
   `assets/`, `tests/`, `readme.txt`, `uninstall.php`.
2. Suite version: set `blank-desk/suite.json` `suite_version` from `0.1.0` to
   `0.2.0` and `schema_target` from `6` to `7`.
3. Migration: add the six dirs to `bd_plugin_dirs()` in
   `blank-desk-core/includes/migrate.php` and add one migration step that makes
   the new tables. Update `blank-desk/VERSION` at release.
4. Scripts:
   - `scripts/setup-fresh.sh` and `scripts/wpcli-setup.sh` — install and activate
     the six plugins.
   - `scripts/export-sellable.sh` — add six `export_one` lines with the names in
     section 2.
   - `docker-compose.staging.yml` — mount the six dirs in `wp`, `cli`, `cron`.
5. Docs and lists:
   - `blank-desk/README.md`, `blank-desk/docs/` (new `ai-desk-plugin.md`,
     `story-importance-plugin.md`, `breaking-popup-plugin.md`,
     `homepage-rank-plugin.md`, `factcheck-plugin.md`,
     `corrections-plugin.md`).
   - `PLUGIN-FEATURES-LIST.md` — count 28 → 34 and entries #28 to #33 with
     sellable names.
   - Root `README.md` and `blank-desk/README.md` counts.
6. Plain stacks: add plugins to activation lists in
   `wordpress-plain/setup.sh`, `wordpress-plain-optimize/setup.sh`,
   `saved-wordpress-plain/setup.sh`; sync plugin folders into each stack's
   `plugins/` and `wordpress/wp-content/plugins/`.
7. Build checks:
   - `dist/` — rebuild 34 zips and `checksums.txt`.
   - Sellable library — rebuild 26 products and checksums. Run the DEC-001
     check: no `tests/` or `docs/` path in any sale zip.
   - `php -l` on new PHP files; `node --check` on new JS; JSON parse checks.
   - Pure suite tests `tests/run.php` (now 77 passed — add new cases).
   - Live test file per plugin: `tests/live-ai-desk.php`,
     `tests/live-story-importance.php`, `tests/live-breaking-popup.php`,
     `tests/live-homepage-rank.php`, `tests/live-factcheck.php`,
     `tests/live-corrections.php`. Add them to `suite.json`.
8. Changelog: add one entry per build phase to
   `Mainchangelog-2026-12-16.txt` (use the date of the build) and copy it to
   `blank-desk/Mainchangelog-<date>.txt` and the root `Mainchangelog-<date>.txt`.
9. GitHub update: `git add` only the changed files, commit with a clear message,
   and `git push` the `blank-desk-backoffice` repo. This repo is the upgraded
   Plain Global repo.

## 5. Sellable library changes

- `Plugin/Wordpress-Plugins/` gets one folder per plugin: section 2 names.
- `Plugin/Wordpress-Plugins/dist/` gets one zip per plugin plus
  `checksums.txt`.
- Each sale copy has its own `readme.txt` that says: what the plugin does,
  install steps, which plugins make it better (optional), and that it works
  alone with any theme.
- No tests or docs in sale copies.
- The `export-sellable.sh` run is the only way to build sale copies. Never edit
  a sale copy by hand.

## 6. Eclectic Edition and Hermes Setup changes

1. Copy the six plugins to `plugins/` in this project and to
   `../EclecticEdition-Hermes-Setup/plugins/`.
2. Add them to the activation list in `setup.sh` here and in the setup repo.
3. Theme integration in `themes/eclectic-edition/`:
   - Popup: load `blank-desk-breaking-popup` assets through the plugin. The
     theme adds no popup code.
   - Homepage: `template-parts/bdnr-home.php` uses `bd_home_rank_list()` with
     `function_exists` guard. Keep the current order when the plugin is off.
   - Article: show correction note after the story when
     `bd_correction_note()` exists. Show fact-check label when
     `bd_factcheck_get()` exists.
   - Every call is guarded. The theme must still work if a plugin is off.
4. Hermes side:
   - Register the new commands and webhook events. Update
     `support/docs/hermes-command-map.md` and `support/docs/mcp-tools.md`.
   - Add policy checks for "publish needs human", "legal wording needs human",
     and "level C plans only".
   - Add worker role prompts and role-to-level mapping in `hermes/`.
5. Tests: existing routing and preference checks still pass; each new live test
   passes; `scripts/check-theme.sh` and `scripts/check-versions.sh` pass.
6. Release records: `CHANGELOG.md` (theme bump to 1.0.6 and package 0.1.5 if
   theme files change), `CHATS.md`, and the feature docs. Sync the Hermes Setup
   repo, then commit and push both repos.

## 7. Build order and phases

| Phase | Work | Done when |
|---|---|---|
| 0 | This plan and name list | Plan is in all three repos |
| 1 | `blank-desk-story-importance` | Plain suite + sellable + docs + tests pass |
| 2 | `blank-desk-ai-desk` | Roles, queue, approvals, audit, policy, bridge live in Hermes |
| 3 | `blank-desk-breaking-popup` | Popup shows per rules and needs editor approval |
| 4 | `blank-desk-homepage-rank` | Top five ranked, pin and override work |
| 5 | `blank-desk-factcheck` | Claim list, sources and review flow work |
| 6 | `blank-desk-corrections` | Diff, note, all languages and approval work |
| 7 | Eclectic theme and Hermes sync | Theme shows popup, ranked homepage, corrections, fact-check |

Build one plugin fully in the plain suite first. Export its sellable copy.
Then sync it to Eclectic and Hermes Setup. Repeat for each plugin. This keeps
one source of truth and small review steps.

## 8. Open decisions

Recommended answer is listed first.

1. Hard dependency: no. AI Desk stays optional. Other plugins work alone and
   use AI Desk when active.
2. Storage: dedicated tables with post meta cache, as in the feature map.
3. Who approves: Chief editor and Section editor by default. Change through
   `bd_approve_ai`.
4. Publish rule: no AI role can publish without approval, at any level.
5. Release version: all six start at 1.0.0 and they move together.
6. Plain Global release: suite 0.2.0 / schema 8 shipped Story Importance; suite
   0.3.0 / schema 9 shipped AI Desk with the four AI tables; suite 0.4.0 /
   schema 10 ships Breaking Popup with the popup queue table. Bump again only
   when tables change.
7. Translation links for corrections: use the project's existing link group;
   manual pick when absent.
8. Fact-check language: neutral method, no country names in the method text.
