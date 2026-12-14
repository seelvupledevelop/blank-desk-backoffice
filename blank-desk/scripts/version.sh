#!/usr/bin/env bash
# version.sh — read, check or move the suite version. One number for the whole package of plugins.
#
#   sh scripts/version.sh                 show the version and where it is written
#   sh scripts/version.sh --check         fail when VERSION, suite.json and the core constant disagree
#   sh scripts/version.sh --set 0.1.1     write one version in all three places
#   sh scripts/version.sh --bump patch    patch (0.1.0 -> 0.1.1), minor (0.1.x -> 0.2.0), major (0.x -> 1.0.0)
#
# An upgrade is: bump the number, honest changelog entry, build the zips, install or copy them, then run
# scripts/check-all.sh. A desk records the suite version in option bd_suite_version, so an installed desk can
# prove which version it runs.
set -eu

HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/.." && pwd)
VF="$ROOT/VERSION"
JF="$ROOT/suite.json"
CF="$ROOT/plugins/blank-desk-core/blank-desk-core.php"

read_version(){ tr -d ' \n\r' < "$VF"; }
read_json(){ sed -n 's/.*"suite_version"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' "$JF" | head -1; }
read_core(){ sed -n "s/.*BD_SUITE_VERSION'*,*[[:space:]]*'\([0-9][^']*\)'.*/\1/p" "$CF" | head -1; }

show(){
  printf 'suite version\n  VERSION          %s\n  suite.json       %s\n  core constant    %s\n' \
    "$(read_version)" "$(read_json)" "$(read_core)"
}

check(){
  local v j c rc=0
  v=$(read_version); j=$(read_json); c=$(read_core)
  [ "$v" = "$j" ] || { echo "FAIL VERSION ($v) and suite.json ($j) disagree"; rc=1; }
  [ "$v" = "$c" ] || { echo "FAIL VERSION ($v) and the core constant ($c) disagree"; rc=1; }
  case "$v" in [0-9]*.[0-9]*.[0-9]*) ;; *) echo "FAIL $v is not MAJOR.MINOR.PATCH"; rc=1;; esac
  [ "$rc" -eq 0 ] && echo "VERSION_OK $v" || echo "VERSION_FAIL"
  return $rc
}

write_version(){
  local new="$1"
  case "$new" in [0-9]*.[0-9]*.[0-9]*) ;; *) echo "FAIL $new is not MAJOR.MINOR.PATCH"; exit 1;; esac
  printf '%s\n' "$new" > "$VF"
  sed -i "s/\"suite_version\"[[:space:]]*:[[:space:]]*\"[^\"]*\"/\"suite_version\": \"$new\"/" "$JF"
  sed -i "s/define('BD_SUITE_VERSION',[[:space:]]*'[^']*')/define('BD_SUITE_VERSION','$new')/" "$CF"
  # One line in the release report, when that file is there.
  if [ -f "$ROOT/docs/release-report.md" ]; then
    sed -i "s/^- Suite version: .*/- Suite version: $new/" "$ROOT/docs/release-report.md"
    grep -q '^- Suite version: ' "$ROOT/docs/release-report.md" || \
      sed -i "1a - Suite version: $new" "$ROOT/docs/release-report.md"
  fi
  echo "SET $new"
  show
  check
}

bump(){
  local part="$1" v a b c
  v=$(read_version); a=${v%%.*}; rest=${v#*.}; b=${rest%%.*}; c=${rest#*.}
  case "$part" in
    major) a=$((a+1)); b=0; c=0;;
    minor) b=$((b+1)); c=0;;
    patch) c=$((c+1));;
    *) echo "FAIL --bump takes major, minor or patch"; exit 1;;
  esac
  write_version "$a.$b.$c"
}

case "${1:-}" in
  "") show;;
  --check) check;;
  --set) write_version "${2:-}";;
  --bump) bump "${2:-patch}";;
  -h|--help) sed -n '2,15p' "$0";;
  *) echo "Unknown option: $1"; exit 2;;
esac
