#!/usr/bin/env bash
# ci-test.sh — tests for the local CI/CD environment and the GitHub Actions job.
# Rule .rules/ci-cd.md: this is the only CI/CD environment; these tests prove it stays wired
# and that a fresh checkout of this repository has every script and path the workflow needs.
# Run from anywhere: bash scripts/ci-test.sh
set -u

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$(cd "$ROOT/.." && pwd)"
WF_DIR="$REPO/.github/workflows"
WF="$WF_DIR/ci.yml"
FAIL=0
PASS=0
ok() { PASS=$((PASS+1)); printf 'PASS %s\n' "$1"; }
bad() { FAIL=$((FAIL+1)); printf 'FAIL %s\n' "$1" >&2; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }

T="$(mktemp -d)"
cleanup() { rm -rf "$T"; }
trap cleanup EXIT

IN_GIT=0
git -C "$REPO" rev-parse --is-inside-work-tree >/dev/null 2>&1 && IN_GIT=1
# A path resolves in a fresh checkout when it is in the repository tree and not gitignored.
repo_path_ok() {
  local p="$1"
  [ -e "$REPO/$p" ] || return 1
  if [ "$IN_GIT" = 1 ]; then git -C "$REPO" check-ignore -q "$p" && return 1; fi
  return 0
}

# --- The workflow and the rule ---
check "workflow-exists" "[ -f '$WF' ]"
check "one-workflow-only" "[ \$(ls '$WF_DIR'/*.yml '$WF_DIR'/*.yaml 2>/dev/null | wc -l | tr -d ' ') = 1 ]"
check "workflow-checkout-step" "grep -q 'actions/checkout@' '$WF'"
check "workflow-no-extra-checkout-need" "! grep -qE 'repository:|submodules:|token:' '$WF'"
check "workflow-runs-on-push" "grep -qE '^[[:space:]]*push:' '$WF'"
check "workflow-calls-ci-local" "grep -q 'bash blank-desk/scripts/ci-local.sh' '$WF'"
check "workflow-uploads-report" "grep -q 'actions/upload-artifact' '$WF'"
check "workflow-no-direct-gate" "! grep -q 'check-all.sh' '$WF'"
check "workflow-no-direct-docker" "! grep -q 'docker compose' '$WF'"

# --- The workflow YAML parses, and its single entry point and report path are self-consistent ---
if command -v python3 >/dev/null 2>&1 && python3 -c 'import yaml' >/dev/null 2>&1; then
  if python3 - "$WF" "$REPO" > "$T/wf.out" 2>&1 <<'PY'
import os, re, sys
import yaml
wf, repo = sys.argv[1], sys.argv[2]
with open(wf) as fh:
    doc = yaml.safe_load(fh)
assert isinstance(doc, dict), "workflow is not a mapping"
# YAML 1.1 parsers read a bare on: as boolean True; YAML 1.2 reads it as the string "on".
trig = doc.get("on", doc.get(True))
assert trig is not None, "no on: trigger"
if isinstance(trig, str):
    trig = {trig: None}
assert "push" in trig, "push trigger missing"
jobs = doc.get("jobs")
assert isinstance(jobs, dict) and len(jobs) == 1, "expected exactly one job"
job = list(jobs.values())[0]
steps = job.get("steps") if isinstance(job, dict) else None
assert isinstance(steps, list) and steps, "no steps"
runs = [str(s.get("run", "")) for s in steps if isinstance(s, dict) and s.get("run")]
uses = [str(s.get("uses", "")) for s in steps if isinstance(s, dict) and s.get("uses")]
assert len(runs) == 1, "expected exactly one run step (single entry point)"
run = runs[0]
m = re.search(r"\bbash\s+([\w./-]+\.sh)\b", run)
assert m, "run step does not call a shell script"
entry = m.group(1)
assert entry == "blank-desk/scripts/ci-local.sh", "entry point is not blank-desk/scripts/ci-local.sh: " + entry
assert os.path.isfile(os.path.join(repo, entry)), "entry script missing in checkout: " + entry
assert any(u.startswith("actions/checkout@") for u in uses), "no actions/checkout step"
rm = re.search(r"--report\s+([\w./-]+)", run)
assert rm, "no --report argument"
rep = rm.group(1)
rep_from_repo = rep if rep.startswith("blank-desk/") else os.path.join("blank-desk", rep)
art_paths = []
for s in steps:
    if isinstance(s, dict) and str(s.get("uses", "")).startswith("actions/upload-artifact@"):
        with_ = s.get("with") or {}
        p = with_.get("path", "")
        art_paths += [x.strip() for x in str(p).splitlines() if x.strip()]
assert rep_from_repo in art_paths, "report path %s is not the uploaded artifact %s" % (rep_from_repo, art_paths)
print("OK")
PY
  then ok "workflow-yaml-parses-and-shape"; else bad "workflow-yaml-parses-and-shape: $(tail -1 "$T/wf.out")"; fi
elif command -v ruby >/dev/null 2>&1 && ruby -ryaml -e 'YAML.load_file(ARGV[0])' "$WF" >/dev/null 2>&1; then
  ok "workflow-yaml-parses"
else
  bad "workflow-yaml-parses (no python3 with yaml and no ruby yaml found)"
fi

# --- Every path the workflow and the local environment need is in the checkout, not gitignored ---
for p in \
  .github/workflows/ci.yml \
  blank-desk/scripts/ci-local.sh \
  blank-desk/scripts/ci-test.sh \
  blank-desk/scripts/check-all.sh \
  blank-desk/scripts/setup-fresh.sh \
  blank-desk/scripts/install-package.sh \
  blank-desk/scripts/build-zips.sh \
  blank-desk/scripts/suite-smoke.php \
  blank-desk/docker-compose.staging.yml \
  blank-desk/suite.json \
  blank-desk/VERSION \
  blank-desk/plugins \
  blank-desk/docs \
  blank-desk/tests/run.php \
  blank-desk/.rules/ci-cd.md; do
  check "checked-out-path:$p" "repo_path_ok '$p'"
done

# --- External pieces are gitignored and provisioned by ci-local.sh itself ---
check "dev-plugins-provisioned-by-ci-local" "grep -q 'action-scheduler.4.2.0.zip' '$ROOT/scripts/ci-local.sh' && grep -q 'query-monitor.4.2.0.zip' '$ROOT/scripts/ci-local.sh'"
check "wordpress-core-provisioned-by-ci-local" "grep -q 'wordpress.org/latest.tar.gz' '$ROOT/scripts/ci-local.sh'"
check "plain-stack-provisioned-by-ci-local" "grep -q 'BD_PLAIN_DIR' '$ROOT/scripts/ci-local.sh'"
if [ "$IN_GIT" = 1 ]; then
  check "dev-plugins-is-gitignored" "git -C '$REPO' check-ignore -q blank-desk/dev-plugins"
  check "workflow-not-gitignored" "! git -C '$REPO' check-ignore -q .github/workflows/ci.yml"
fi

check "rule-ci-cd-exists" "[ -f '$ROOT/.rules/ci-cd.md' ]"
check "rule-listed-in-readme" "grep -q 'ci-cd.md' '$ROOT/.rules/README.md'"
check "rule-names-ci-local" "grep -q 'ci-local.sh' '$ROOT/.rules/ci-cd.md'"
check "rule-one-environment" "grep -qi 'only' '$ROOT/.rules/ci-cd.md'"
if [ -f "$ROOT/../.rules/ci-cd.md" ]; then
  check "rule-mirror-matches" "cmp -s '$ROOT/.rules/ci-cd.md' '$ROOT/../.rules/ci-cd.md'"
fi
if [ -f "$ROOT/../../.rules/ci-cd.md" ]; then
  check "rule-workspace-mirror-matches" "cmp -s '$ROOT/.rules/ci-cd.md' '$ROOT/../../.rules/ci-cd.md'"
fi

# --- The local environment script ---
check "ci-local-syntax" "bash -n '$ROOT/scripts/ci-local.sh'"
check "ci-test-syntax" "bash -n '$ROOT/scripts/ci-test.sh'"
check "check-all-syntax" "bash -n '$ROOT/scripts/check-all.sh'"
check "ci-local-runs-tests" "grep -q 'scripts/ci-test.sh' '$ROOT/scripts/ci-local.sh'"
check "ci-local-runs-gate-both-install" "grep -q 'check-all.sh --compose docker-compose.staging.yml --both --install' '$ROOT/scripts/ci-local.sh'"
check "ci-local-sets-report" "grep -q -- '--report' '$ROOT/scripts/ci-local.sh'"
check "ci-local-has-teardown" "grep -q 'trap teardown EXIT' '$ROOT/scripts/ci-local.sh'"
check "check-all-supports-plain-dir" "grep -q 'BD_PLAIN_DIR' '$ROOT/scripts/check-all.sh'"

bash "$ROOT/scripts/ci-local.sh" --help > "$T/help.out" 2>&1
HELP_RC=$?
check "ci-local-help-exit0" "[ '$HELP_RC' -eq 0 ] && grep -q -- '--dry-run' '$T/help.out'"
check "ci-local-bad-option-exit2" "bash '$ROOT/scripts/ci-local.sh' --not-an-option >/dev/null 2>&1; [ \$? -eq 2 ]"
bash "$ROOT/scripts/check-all.sh" --help > "$T/check-help.out" 2>&1
check "check-all-help-both-install" "grep -q -- '--both' '$T/check-help.out' && grep -q -- '--install' '$T/check-help.out'"

# --- Dry run must not call docker, and must print every step ---
cat > "$T/docker" <<'EOF'
#!/bin/sh
echo called >> "$DOCKER_CALLED"
exit 1
EOF
chmod +x "$T/docker"
DOCKER_CALLED="$T/docker-called" PATH="$T:$PATH" bash "$ROOT/scripts/ci-local.sh" --dry-run --report reports/ci-test-dry.txt > "$T/dry.out" 2>&1
DRYRC=$?
check "dry-run-exit0" "[ '$DRYRC' -eq 0 ]"
check "dry-run-no-docker" "[ ! -f '$T/docker-called' ]"
check "dry-run-prints-ci-test" "grep -q 'CI STEP ci-test' '$T/dry.out'"
check "dry-run-prints-dev-plugins" "grep -q 'CI STEP dev-plugins' '$T/dry.out'"
check "dry-run-prints-staging" "grep -q 'CI STEP staging-up' '$T/dry.out' && grep -q 'CI STEP staging-setup' '$T/dry.out' && grep -q 'CI STEP staging-uploads' '$T/dry.out'"
check "dry-run-prints-plain" "grep -q 'CI STEP plain-setup' '$T/dry.out'"
check "dry-run-prints-gate" "grep -q 'CI STEP gate' '$T/dry.out' && grep -q -- '--both --install' '$T/dry.out'"
check "dry-run-prints-report" "grep -q 'reports/ci-test-dry.txt' '$T/dry.out'"
check "dry-run-prints-teardown" "grep -q 'CI STEP teardown' '$T/dry.out'"
check "dry-run-no-report-written" "[ ! -f '$ROOT/reports/ci-test-dry.txt' ]"

printf 'CI_CD_TEST pass=%d fail=%d\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]
