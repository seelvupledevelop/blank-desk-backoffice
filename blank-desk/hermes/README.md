# Blank Desk Hermes AI package

This folder makes Blank Desk reusable with Hermes AI on any news site.

- `policy/editorial-policy.md` — shared editorial policy and DO/DON'T rules.
- `schemas/article-contract.json` — structured article output contract.
- `ai-desk-map.json` — 23 newsroom roles with an explicit professional
  `allowed_commands` allowlist (no `*`), unlimited daily jobs (0 = no cap) per
  role across all desks, and the skill-to-role map.
- `skills/<skill>/SKILL.md` — native Hermes skills customized for Blank Desk
  commands. All 24 skills cover the 23 newsroom roles.

## Install automatically

From the Blank Desk project root:

```sh
sh scripts/install-hermes-ai.sh
```

The installer:

1. Starts the stack and installs Blank Desk if needed.
2. Activates `blank-desk-ai-desk`, `blank-desk-mcp` and `blank-desk-automation`.
3. Runs the AI Desk upgrade (existing daily caps become unlimited (0) and old
   `*` role command lists become the professional per-role allowlists).
4. Creates `.hermes-key` and `.ai-desk-webhook-secret` with mode 600 when
   missing. It never prints secret values.
5. Syncs the roles, unlimited daily default, policy version and 24 skills into WordPress.
6. When the `hermes` command exists, installs the skills into
   `~/.hermes/skills/blank-desk/`, writes the MCP key to `~/.hermes/.env`, and
   adds the `blank-desk` MCP server and `skills.auto_load` entry to
   `~/.hermes/config.yaml`.

The script is safe to run again. It keeps existing keys and existing managed
MCP settings.

## Other news sites

Copy the `hermes/` folder and `scripts/install-hermes-ai.sh`,
`scripts/sync-hermes-ai.php` into any Blank Desk project that has a WordPress
site and the `blank-desk-ai-desk`, `blank-desk-automation` and `blank-desk-mcp`
plugins. Set `BD_SITE_URL`, `BD_ADMIN_USER` and the compose file in `.env`, then
run the same command.

## Command rules

Read `docs/command-do-dont.md` for the exact DO and DON'T rule of every command.
Read `docs/hermes-command-map.md` for the feature map.
