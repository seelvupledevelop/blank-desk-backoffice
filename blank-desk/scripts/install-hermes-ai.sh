#!/usr/bin/env bash
# One-command Hermes AI setup for Blank Desk.
# Starts the stack, ensures AI Desk/MCP/automation, creates local keys once,
# syncs the 23 roles (unlimited daily jobs) and 24 skills, and configures Hermes when
# the hermes command exists. Safe to run again. Never prints secret values.
set -eu
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
if [ -f .env ]; then set -a; . ./.env; set +a; fi

COMPOSE="${BD_COMPOSE_FILE:-}"
if [ -z "$COMPOSE" ]; then
  if [ -f docker-compose.staging.yml ]; then COMPOSE="docker-compose.staging.yml"; else COMPOSE="docker-compose.yml"; fi
fi
[ -f "$COMPOSE" ] || { echo "ERROR: compose file not found: $COMPOSE" >&2; exit 1; }
URL="${BD_SITE_URL:-http://127.0.0.1:${BD_WP_PORT:-8181}}"
ADMIN_USER="${BD_ADMIN_USER:-deskadmin}"
HERMES_HOME="${HERMES_HOME:-$HOME/.hermes}"
if [ -z "${HERMES_BIN:-}" ]; then
  if command -v hermes >/dev/null 2>&1; then HERMES_BIN="$(command -v hermes)"
  elif [ -x "$HOME/.local/bin/hermes" ]; then HERMES_BIN="$HOME/.local/bin/hermes"
  else HERMES_BIN="hermes"; fi
fi
KEY_FILE="$ROOT/.hermes-key"
SECRET_FILE="$ROOT/.ai-desk-webhook-secret"
HERMES_SRC="$ROOT/hermes"

[ -f "$HERMES_SRC/ai-desk-map.json" ] || { echo "ERROR: missing $HERMES_SRC/ai-desk-map.json" >&2; exit 1; }
[ -f "$ROOT/scripts/sync-hermes-ai.php" ] || { echo "ERROR: missing scripts/sync-hermes-ai.php" >&2; exit 1; }

dc() { docker compose -f "$COMPOSE" "$@"; }
wp() { dc --profile cli run --rm cli wp --allow-root "$@"; }

echo "== start stack ($COMPOSE)"
dc up -d

try_install=0
i=0
until wp core is-installed >/dev/null 2>&1; do
  i=$((i+1))
  if [ "$i" -eq 4 ]; then try_install=1; break; fi
  sleep 2
done
if [ "$try_install" = "1" ]; then
  if [ -f "$ROOT/scripts/setup-fresh.sh" ] && [ "$COMPOSE" = "docker-compose.staging.yml" ]; then
    echo "== install WordPress for the staging stack"
    dc --profile cli run --rm --entrypoint sh cli sh /bd-scripts/setup-fresh.sh
  else
    echo "ERROR: WordPress is not installed. Run the site setup first, then run this installer again." >&2
    exit 1
  fi
fi
URL="$(wp option get home 2>/dev/null | tail -1 | tr -d '\r')"
URL="${URL:-${BD_SITE_URL:-http://127.0.0.1:${BD_WP_PORT:-8181}}}"

echo "== activate AI Desk, MCP and automation"
wp plugin activate blank-desk-ai-desk blank-desk-mcp blank-desk-automation >/dev/null 2>&1 || true
wp eval 'if(function_exists("bd_ai_install")) bd_ai_install(); echo "AI_DESK_ACTIVE\n";'

if [ ! -s "$KEY_FILE" ]; then
  echo "== create Hermes admin MCP key"
  LINE="$(wp bd-mcp key create --name=hermes --user="$ADMIN_USER" --scope=admin 2>&1 | grep -E '^KEY [0-9]+ bdmcp_' | tail -1 || true)"
  KEY="$(printf '%s\n' "$LINE" | awk '{print $3}')"
  if [ -z "$KEY" ]; then echo "ERROR: could not create the Hermes MCP key" >&2; exit 1; fi
  umask 077
  printf '%s' "$KEY" > "$KEY_FILE"
  chmod 600 "$KEY_FILE"
  echo "WROTE $KEY_FILE (mode 600; value not shown)"
else
  chmod 600 "$KEY_FILE" 2>/dev/null || true
  echo "SKIP $KEY_FILE (already present)"
fi

if [ ! -s "$SECRET_FILE" ]; then
  echo "== create AI Desk webhook secret"
  umask 077
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex 32 > "$SECRET_FILE"
  else
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$SECRET_FILE"
  fi
  chmod 600 "$SECRET_FILE"
  echo "WROTE $SECRET_FILE (mode 600; value not shown)"
else
  chmod 600 "$SECRET_FILE" 2>/dev/null || true
  echo "SKIP $SECRET_FILE (already present)"
fi

echo "== set webhook secret option"
BD_AI_WEBHOOK_SECRET="$(cat "$SECRET_FILE")" dc --profile cli run --rm -e BD_AI_WEBHOOK_SECRET cli wp --allow-root eval '
$s=(string)getenv("BD_AI_WEBHOOK_SECRET");
if($s!==""){ update_option("bd_ai_webhook_secret",sanitize_text_field($s),false); echo "SET bd_ai_webhook_secret\n"; }
' | grep -v 'BD_MEDIA_RIGHTS\|Warning\|Notice\|Container ' || true

echo "== sync roles and skills from hermes/"
dc --profile cli run --rm -v "$HERMES_SRC:/bd-hermes:ro" -e BD_HERMES_DIR=/bd-hermes \
  cli wp --allow-root eval-file /bd-scripts/sync-hermes-ai.php 2>&1 \
  | grep -v 'BD_MEDIA_RIGHTS\|Warning\|Notice\|Container '

if [ "${BD_SKIP_HERMES_CONFIG:-0}" != "1" ] && command -v "$HERMES_BIN" >/dev/null 2>&1; then
  echo "== install Hermes skills and MCP config"
  SKILL_ROOT="$HERMES_HOME/skills/blank-desk"
  mkdir -p "$SKILL_ROOT" "$HERMES_HOME"
  count=0
  for src in "$HERMES_SRC"/skills/*/; do
    [ -f "$src/SKILL.md" ] || continue
    name="$(basename "$src")"
    mkdir -p "$SKILL_ROOT/$name"
    cp "$src/SKILL.md" "$SKILL_ROOT/$name/SKILL.md"
    count=$((count+1))
  done
  mkdir -p "$SKILL_ROOT/_shared/policy" "$SKILL_ROOT/_shared/schemas"
  cp "$HERMES_SRC/policy/editorial-policy.md" "$SKILL_ROOT/_shared/policy/editorial-policy.md"
  cp "$HERMES_SRC/schemas/article-contract.json" "$SKILL_ROOT/_shared/schemas/article-contract.json"
  echo "Installed skills: $count"

  python3 - "$HERMES_HOME/.env" "$KEY_FILE" <<'PY'
import sys
from pathlib import Path
env_path = Path(sys.argv[1])
key = Path(sys.argv[2]).read_text(encoding="utf-8").strip()
lines = env_path.read_text(encoding="utf-8").splitlines() if env_path.is_file() else []
out, found = [], False
for line in lines:
    if line.startswith("BLANK_DESK_MCP_KEY="):
        out.append("BLANK_DESK_MCP_KEY=" + key)
        found = True
    else:
        out.append(line)
if not found:
    out.append("BLANK_DESK_MCP_KEY=" + key)
env_path.parent.mkdir(parents=True, exist_ok=True)
env_path.write_text("\n".join(out) + "\n", encoding="utf-8")
env_path.chmod(0o600)
PY

  python3 - "$HERMES_HOME/config.yaml" "$URL" <<'PY'
import sys
from pathlib import Path
cfg_path = Path(sys.argv[1])
url = sys.argv[2].rstrip("/") + "/wp-json/blank-desk/v1/mcp"
marker = "# Blank Desk MCP (managed by scripts/install-hermes-ai.sh)"
block = (
    marker + "\n"
    "mcp_servers:\n"
    "  blank-desk:\n"
    f"    url: {url}\n"
    "    headers:\n"
    "      Authorization: \"Bearer ${BLANK_DESK_MCP_KEY}\"\n"
)
text = cfg_path.read_text(encoding="utf-8") if cfg_path.is_file() else ""
if marker in text:
    start = text.index(marker)
    lines = text[start:].splitlines()
    end = len(lines)
    for i, line in enumerate(lines[2:], start=2):
        if line and not line.startswith(" ") and not line.startswith("#") and ":" in line:
            end = i
            break
    rest = "\n".join(lines[end:])
    text = text[:start] + block + ("\n" + rest if rest.strip() else "")
else:
    if "\nmcp_servers:" in text or text.startswith("mcp_servers:"):
        print("NOTE: unmanaged top-level mcp_servers block exists in config.yaml; merge the blank-desk server by hand.")
        # Live key must stay in .env; do not print it.
        sys.exit(0)
    text = text.rstrip() + "\n\n" + block
auto_skill = "blank-desk-newsroom"
if "\nskills:\n" in text:
    s_start = text.index("\nskills:\n") + 1
    tail_lines = text[s_start:].splitlines()
    s_end = len(text)
    for i, line in enumerate(tail_lines[1:], start=1):
        if line and not line.startswith(" ") and not line.startswith("#") and ":" in line:
            s_end = s_start + sum(len(x) + 1 for x in tail_lines[:i])
            break
    block_text = text[s_start:s_end]
    if "auto_load:" not in block_text:
        lines = block_text.splitlines()
        lines.insert(1, "  auto_load:\n    - " + auto_skill)
        block_text = "\n".join(lines) + "\n"
    elif auto_skill not in block_text:
        lines = block_text.splitlines()
        for i, line in enumerate(lines):
            if line.startswith("  auto_load:"):
                lines.insert(i + 1, "    - " + auto_skill)
                break
        block_text = "\n".join(lines) + "\n"
    text = text[:s_start] + block_text + text[s_end:]
else:
    text = text.rstrip() + "\n\nskills:\n  auto_load:\n    - " + auto_skill + "\n"
cfg_path.parent.mkdir(parents=True, exist_ok=True)
cfg_path.write_text(text, encoding="utf-8")
PY
  echo "Configured $HERMES_HOME/config.yaml (MCP server blank-desk, auto_load blank-desk-newsroom)"
else
  echo "NOTE: hermes command not found or Hermes config skipped; WordPress sync is complete."
  echo "      Install Hermes, then run this script again to copy skills and set MCP config."
fi

echo "== done"
echo "  site:    $URL"
echo "  admin:   $URL/wp-admin ($ADMIN_USER)"
echo "  MCP:     $URL/wp-json/blank-desk/v1/mcp"
echo "  catalog: $URL/wp-json/blank-desk/v1/ai/catalog"
echo "  roles:   23 roles, unlimited daily jobs per role across all desks"
echo "  skills:  24 native skills in hermes/skills"
echo "HERMES_AI_INSTALL_OK"
