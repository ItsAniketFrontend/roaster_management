#!/usr/bin/env bash
# Runs on the Hostinger server: point the site back at the previous release.
# Usage: bash -s < deploy/rollback.sh
set -euo pipefail

APP="$HOME/apps/roaster"
PHP=/opt/alt/php84/usr/bin/php
PREVIOUS="$(cat "$APP/previous_release" 2>/dev/null || true)"

if [ -z "$PREVIOUS" ] || [ ! -d "$PREVIOUS" ]; then
    echo "No previous release to roll back to" >&2
    exit 1
fi

ln -sfn "$PREVIOUS" "$APP/current.next"
mv -Tf "$APP/current.next" "$APP/current"
"$PHP" artisan queue:restart --no-interaction || true
echo "Rolled back to $PREVIOUS"
