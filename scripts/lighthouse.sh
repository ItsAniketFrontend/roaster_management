#!/usr/bin/env bash
# Lighthouse CI on the key pages (FRONTEND.md, "Keeping it fast"). Fails when
# performance or accessibility scores below 90 (lighthouserc.json).
#
# Needs the app running at LHCI_BASE_URL with a built frontend, and a verified
# user LHCI_EMAIL / LHCI_PASSWORD. Signed-in pages get that user's session
# cookie. CI runs this in .github/workflows/lighthouse.yml.
#
# Add pages here as they are built (roster, /app).
set -euo pipefail

BASE="${LHCI_BASE_URL:-http://127.0.0.1:8000}"
EMAIL="${LHCI_EMAIL:?Set LHCI_EMAIL}"
PASSWORD="${LHCI_PASSWORD:?Set LHCI_PASSWORD}"
LHCI="${LHCI_BIN:-npx --yes @lhci/cli@0.18.0}"

PUBLIC_PAGES=(/login)
SIGNED_IN_PAGES=(/dashboard)

jar="$(mktemp)"
trap 'rm -f "$jar"' EXIT

# Sign in the way a browser does: get the XSRF cookie, then post the form.
curl -fsS -c "$jar" -b "$jar" "$BASE/login" -o /dev/null
xsrf="$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar")"
xsrf="$(node -e 'process.stdout.write(decodeURIComponent(process.argv[1]))' "$xsrf")"
status="$(curl -sS -c "$jar" -b "$jar" -o /dev/null -w '%{http_code} %{redirect_url}' \
    -H "X-XSRF-TOKEN: $xsrf" -H 'Accept: text/html' \
    --data-urlencode "email=$EMAIL" --data-urlencode "password=$PASSWORD" "$BASE/login")"

if [[ "$status" != "302 $BASE/dashboard" ]]; then
    echo "Sign-in for Lighthouse failed: $status" >&2
    exit 1
fi

# curl writes HttpOnly cookies with a "#HttpOnly_" prefix; keep those, skip comments.
cookie="$(awk '/^#HttpOnly_/ || !/^#/ { if (NF == 7) printf "%s=%s; ", $6, $7 }' "$jar")"
headers="$(node -e 'process.stdout.write(JSON.stringify({ Cookie: process.argv[1] }))' "$cookie")"

rm -rf .lighthouseci

for page in "${PUBLIC_PAGES[@]}"; do
    $LHCI collect --additive --url="$BASE$page"
done

for page in "${SIGNED_IN_PAGES[@]}"; do
    $LHCI collect --additive --url="$BASE$page" --settings.extraHeaders="$headers"
done

$LHCI upload
$LHCI assert
