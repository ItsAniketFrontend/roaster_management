#!/usr/bin/env bash
# Deploy the committed code (HEAD) to roaster.akshva.in over SSH.
#
#   bash deploy/deploy.sh
#
# Needs: git, PHP 8.4 + Composer (Laravel Herd on Windows), Node 22+, ssh, tar,
# and an SSH host alias "roaster-akshva" in ~/.ssh/config (see DEPLOYMENT.md).
# Builds a clean copy of HEAD, so uncommitted changes and the local .env are
# never uploaded. Rolls back if the site doesn't respond.
#
# The build folder (DEPLOY_BUILD_DIR, default ~/.cache/shiftgrid-deploy) is
# kept between deploys: everything in it except vendor/ and node_modules/ is
# deleted and re-extracted from HEAD each time, so Composer and npm only change
# what changed instead of unpacking every package again.
set -euo pipefail

SSH_HOST="${DEPLOY_SSH_HOST:-roaster-akshva}"
SITE_URL="${DEPLOY_SITE_URL:-https://roaster.akshva.in}"
ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"

step() { printf '\n==> %s\n' "$*"; }

# PHP and Composer: use them from PATH, or from Laravel Herd on Windows.
HERD_BIN="${USERPROFILE:-$HOME}/.config/herd/bin"
HERD_BIN="${HERD_BIN//\\//}"
if command -v php >/dev/null 2>&1; then
    PHP=php
elif [ -x "$HERD_BIN/php84/php.exe" ]; then
    PHP="$HERD_BIN/php84/php.exe"
else
    echo "PHP 8.4 not found (install Laravel Herd or add php to PATH)" >&2
    exit 1
fi
if command -v composer >/dev/null 2>&1; then
    COMPOSER=(composer)
elif [ -f "$HERD_BIN/composer.phar" ]; then
    COMPOSER=("$PHP" "$HERD_BIN/composer.phar")
else
    echo "Composer not found" >&2
    exit 1
fi

if [ -n "$(git status --porcelain)" ]; then
    echo "Note: you have uncommitted changes; only committed code (HEAD) is deployed."
fi

SHA="$(git rev-parse --short HEAD)"
RELEASE="$(date -u +%Y%m%d-%H%M%S)-$SHA"
BUILD="${DEPLOY_BUILD_DIR:-$HOME/.cache/shiftgrid-deploy}"
mkdir -p "$BUILD"
trap 'rm -f "$BUILD/.env"' EXIT

step "Checking SSH access to $SSH_HOST"
ssh -o BatchMode=yes "$SSH_HOST" 'test -f ~/apps/roaster/shared/.env' \
    || { echo "Can't reach $SSH_HOST or ~/apps/roaster/shared/.env is missing" >&2; exit 1; }

step "Building $RELEASE in $BUILD"
find "$BUILD" -mindepth 1 -maxdepth 1 ! -name vendor ! -name node_modules -exec rm -rf {} +
git archive HEAD | tar -x -C "$BUILD"
cd "$BUILD"
cp .env.example .env
# Packages come from Composer's local cache when possible. The security
# advisory check is skipped here (CI runs it): it has hung on a dead
# connection. IPv4 only, for the same reason.
COMPOSER_IPRESOLVE=4 "${COMPOSER[@]}" install --no-dev --prefer-dist --no-interaction --no-progress \
    --optimize-autoloader --no-security-blocking
"$PHP" artisan key:generate --no-interaction
# Reinstall JavaScript packages only when the lock file changed.
if ! cmp -s package-lock.json node_modules/.deploy-package-lock.json 2>/dev/null; then
    npm ci --no-audit --no-fund --prefer-offline
    cp package-lock.json node_modules/.deploy-package-lock.json
fi
npm run build
rm -f .env

step "Uploading"
tar -czf - --anchored --wildcards \
    --exclude=./.git --exclude=./.github --exclude=./.claude --exclude='./.env*' \
    --exclude=./node_modules --exclude=./prototype --exclude=./tests --exclude=./deploy \
    --exclude=./storage --exclude=./public/hot --exclude=./public/storage --exclude='./*.md' \
    --exclude=./.editorconfig --exclude=./.gitattributes --exclude=./.gitignore --exclude=./.npmrc \
    --exclude=./components.json --exclude=./phpstan.neon --exclude=./phpunit.xml --exclude=./pint.json \
    --exclude=./pnpm-workspace.yaml --exclude=./tsconfig.json --exclude=./vite.config.ts \
    --exclude=./package.json --exclude=./package-lock.json --exclude=./scripts --exclude=./lighthouserc.json \
    . | ssh -o BatchMode=yes "$SSH_HOST" \
    "mkdir -p apps/roaster/releases/$RELEASE && tar -xzf - -C apps/roaster/releases/$RELEASE"
cd "$ROOT"

step "Activating"
ssh -o BatchMode=yes "$SSH_HOST" "bash -s -- $RELEASE" < deploy/activate.sh

step "Checking $SITE_URL/up"
for _ in 1 2 3 4 5 6; do
    if curl -fsS --max-time 10 "$SITE_URL/up" > /dev/null; then
        echo "Deployed $RELEASE: $SITE_URL"
        exit 0
    fi
    sleep 5
done

echo "Site did not respond; rolling back" >&2
ssh -o BatchMode=yes "$SSH_HOST" "bash -s" < deploy/rollback.sh
exit 1
