#!/bin/sh
# Build the sellable plugin library from the working plugins.
# Name rule: WordPress <Descriptive Name> + fantasy name.
# Folder: Plugin/Wordpress-Plugins/Wordpress-<Descriptive>--<Fantasy>/
# DEC-001 holds here too: no tests/ and no docs/ in a sale copy or a zip.
# Usage: sh scripts/export-sellable.sh   then: cd Plugin/Wordpress-Plugins/dist && sha256sum -c checksums.txt
set -eu
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SRC="$ROOT/plugins"
LIB="$(cd "$ROOT/../.." && pwd)/Plugin/Wordpress-Plugins"
mkdir -p "$LIB/dist"
rm -f "$LIB"/dist/*.zip "$LIB"/dist/checksums.txt

# source plugin | library folder name (WordPress-<Descriptive>--<Fantasy>)
export_one() {
    src="$SRC/$1"
    name="$2"
    product="$3"
    [ -d "$src" ] || { echo "missing source: $1" >&2; exit 1; }
    case "$name" in
        Wordpress-*--*) ;;
        *) echo "bad library name: $name (must be Wordpress-<Descriptive>--<Fantasy>)" >&2; exit 1 ;;
    esac
    dst="$LIB/$name"
    rm -rf "$dst"
    mkdir -p "$dst"
    cp -R "$src/." "$dst/"
    rm -rf "$dst/tests" "$dst/docs"
    # Rename the bootstrap file so the plugin name matches the folder.
    slug=$(echo "$name" | tr 'A-Z' 'a-z')
    old="$dst/$(basename "$src").php"
    if [ -f "$old" ]; then mv "$old" "$dst/$slug.php"; fi
    # Rewrite the header plugin slug inside the bootstrap file.
    if [ -f "$dst/$slug.php" ]; then
        sed -i "s|Plugin Name: .*|Plugin Name: WordPress $product|" "$dst/$slug.php"
        sed -i "s|Text Domain: .*|Text Domain: $slug|" "$dst/$slug.php"
    fi
    (cd "$LIB" && zip -qr "dist/$name.zip" "$name")
}

export_one blank-desk-consent Wordpress-Cookie-Consent--ConsentDesk "Cookie Consent"
export_one blank-desk-mail    Wordpress-Mail-Delivery--MailDesk "Mail Delivery"
export_one blank-desk-statdesk Wordpress-Global-Statistics--StatDesk "Global Statistics"
export_one blank-desk-scheduler Wordpress-Background-Jobs--JobDesk "Background Jobs"
export_one blank-desk-backup   Wordpress-Backup-Restore--SafeDesk "Backup Restore"
export_one blank-desk-presentations Wordpress-Front-Page-Presentations--PageDesk "Front-Page Presentations"
export_one blank-desk-core Wordpress-Multi-Desk-Newsroom--AtlasDesk "Multi-Desk Newsroom"
export_one blank-desk-editorial Wordpress-Editorial-Workflow--QuillDesk "Editorial Workflow"
export_one blank-desk-automation Wordpress-Automation-Commands--HermesDesk "Automation Commands"
export_one blank-desk-seo Wordpress-Search-Visibility--LumenDesk "Search Visibility"
export_one blank-desk-readers Wordpress-Reader-Accounts--HarborDesk "Reader Accounts"
export_one blank-desk-ads Wordpress-Advertising-Slots--EmberDesk "Advertising Slots"
export_one blank-desk-distribution Wordpress-Distribution-Queue--RelayDesk "Distribution Queue"
export_one blank-desk-media Wordpress-Podcast-Media--EchoDesk "Podcast Media"
export_one blank-desk-guard Wordpress-Security-Guard--AegisDesk "Security Guard"
export_one blank-desk-compat Wordpress-Legacy-Compatibility--BridgeDesk "Legacy Compatibility"
export_one blank-desk-mcp    Wordpress-MCP-Server--SaddleDesk "MCP Server"
export_one blank-desk-grid  Wordpress-Grid-Elements--GridDesk "Grid Elements"
export_one blank-desk-antispam Wordpress-Anti-Spam--SpamDesk "Anti-Spam"
export_one blank-desk-ad-tracker-notice Wordpress-Ad-Tracker-Notice--ClearDesk "Ad & Tracker Notice"
export_one blank-desk-story-importance Wordpress-Story-Importance--PulseDesk "Story Importance"
export_one blank-desk-ai-desk Wordpress-AI-Desk--CortexDesk "AI Desk"
export_one blank-desk-breaking-popup Wordpress-Breaking-Popup--FlashDesk "Breaking Popup"

cd "$LIB/dist"
for z in *.zip; do
    if unzip -l "$z" | grep -qE '/(tests|docs)/'; then
        echo "DEC-001 FAIL: $z holds a tests/ or docs/ path" >&2; exit 1
    fi
done
sha256sum *.zip > checksums.txt
echo "DEC-001 OK: no sale zip holds a tests/ or docs/ path"
echo "EXPORTED $(ls *.zip | wc -l | tr -d ' ') sellable plugins"
cat checksums.txt
