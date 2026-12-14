#!/bin/sh
# Build one zip per plugin and a checksum file that verifies from inside dist/.
# Rule DEC-001 (.rules/release-zips.md): a zip carries the plugin code only.
# tests/ and docs/ are excluded from EVERY zip. No plugin is special, including
# blank-desk-editorial. Every check runs from the repo tree, which both stacks
# mount at wp-content/plugins/<plugin>/. Do not add a per-plugin exception.
# Usage: sh scripts/build-zips.sh   then: cd dist && sha256sum -c checksums.txt
set -eu
cd "$(dirname "$0")/.."
mkdir -p dist
rm -f dist/*.zip dist/checksums.txt
cd plugins
for d in */; do n=$(basename "$d")
  zip -qr "../dist/$n.zip" "$d" -x "*/tests/*"
done
cd ../dist
# DEC-001 self-check: fail loud if any zip holds a tests/ or docs/ path.
for z in *.zip; do
  if unzip -l "$z" | grep -qE '/(tests|docs)/'; then
    echo "DEC-001 FAIL: $z holds a tests/ or docs/ path" >&2; exit 1
  fi
done
echo "DEC-001 OK: no zip holds a tests/ or docs/ path"
sha256sum *.zip > checksums.txt
echo "BUILT $(ls *.zip | wc -l | tr -d ' ') archives"
cat checksums.txt
