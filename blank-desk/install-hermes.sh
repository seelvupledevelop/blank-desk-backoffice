#!/bin/sh
# One-command Hermes AI setup for Blank Desk.
# Usage: sh install-hermes.sh
set -eu
exec sh "$(dirname "$0")/scripts/install-hermes-ai.sh" "$@"
