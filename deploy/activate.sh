#!/usr/bin/env bash
# Runs on the Hostinger server after GitHub Actions has uploaded a release.
# Usage: bash -s -- <release-name> < deploy/activate.sh
# Layout and reasoning: DEPLOYMENT.md
set -euo pipefail

RELEASE="${1:?release name required}"
APP="$HOME/apps/roaster"
PUBLIC_HTML="$HOME/domains/roaster.akshva.in/public_html"
PHP=/opt/alt/php84/usr/bin/php
KEEP=5
DIR="$APP/releases/$RELEASE"

[ -d "$DIR" ] || { echo "Release $DIR not found" >&2; exit 1; }
[ -f "$APP/shared/.env" ] || { echo "$APP/shared/.env is missing" >&2; exit 1; }

cd "$DIR"

# Settings and storage live outside the release and are shared by every release.
rm -rf storage
ln -sfn "$APP/shared/.env" .env
ln -sfn "$APP/shared/storage" storage
ln -sfn ../storage/app/public public/storage

# Prepare the new release while the old one is still serving visitors.
# Migrations must work with both versions of the code (CONTRIBUTING.md).
"$PHP" artisan migrate --force --no-interaction
"$PHP" artisan optimize

# Switch in one step.
PREVIOUS="$(readlink "$APP/current" 2>/dev/null || true)"
ln -sfn "$DIR" "$APP/current.next"
mv -Tf "$APP/current.next" "$APP/current"
printf '%s\n' "$PREVIOUS" > "$APP/previous_release"

# First deploy only: replace Hostinger's placeholder folder with a link to the app.
if [ ! -L "$PUBLIC_HTML" ]; then
    if [ -e "$PUBLIC_HTML" ]; then
        mv "$PUBLIC_HTML" "${PUBLIC_HTML}_old_$(date +%Y%m%d%H%M%S)"
    fi
    ln -s "$APP/current/public" "$PUBLIC_HTML"
fi

# The next scheduled worker picks up the new code.
"$PHP" artisan queue:restart

# Keep the newest releases only.
cd "$APP/releases"
ls -1t | tail -n +$((KEEP + 1)) | xargs -r rm -rf --

echo "Activated $RELEASE (previous: ${PREVIOUS:-none})"
