#!/bin/bash
set -euo pipefail

KEY="${HOME}/.ssh/id_ed25519_hostinger"
REMOTE="u795410059@46.202.158.80"
SSH=(ssh -p 65002 -i "$KEY" -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=25)
RSH="ssh -p 65002 -i ${KEY} -o BatchMode=yes -o IdentitiesOnly=yes"
BASE="/Users/muhmac/Desktop/untitled folder 3/tatabu-backend"
DIST="/Users/muhmac/Desktop/untitled folder 3/tatabu-frontend/dist"

test -f "$KEY" || { echo "MISSING_KEY $KEY"; exit 1; }
test -f "$DIST/index.html" || { echo "MISSING_DIST"; exit 1; }
test -f "$DIST/.htaccess" || { echo "MISSING_HTACCESS"; exit 1; }

JS="$(grep -o 'assets/index-[^"]*\.js' "$DIST/index.html" | head -1)"
echo "bundle: $JS"
grep -q 'https://dashboard.tatabu.io/api' "$DIST/$JS"
if grep -q '127.0.0.1' "$DIST/$JS"; then
  echo "LOCALHOST_IN_BUNDLE"
  exit 1
fi
echo "bundle-ok"

echo "===== CONNECT ====="
"${SSH[@]}" "$REMOTE" 'echo connected; test -f ~/domains/dashboard.tatabu.io/artisan && echo backend-ok; test -d ~/domains/tatabu.io/public_html && echo frontend-ok'

echo "===== FRONTEND ====="
rsync -az --delete --exclude='.DS_Store' --stats -e "$RSH" \
  "$DIST/" "$REMOTE:~/domains/tatabu.io/public_html/"

echo "===== BACKEND ====="
rsync -az --exclude='.DS_Store' --stats -e "$RSH" \
  --exclude='.env' \
  --exclude='.env.*' \
  --exclude='vendor/' \
  --exclude='storage/' \
  --exclude='bootstrap/cache/' \
  --exclude='node_modules/' \
  --exclude='.git/' \
  --exclude='tests/' \
  --exclude='phpunit.xml' \
  --exclude='.phpunit.result.cache' \
  --exclude='public_html/' \
  "$BASE/" "$REMOTE:~/domains/dashboard.tatabu.io/"

echo "===== TRACKER ====="
rsync -az -e "$RSH" \
  "$BASE/public/tracker.js" "$REMOTE:~/domains/dashboard.tatabu.io/public_html/tracker.js"

echo "===== MIGRATE ====="
"${SSH[@]}" "$REMOTE" 'set -e
cd ~/domains/dashboard.tatabu.io
PHP=/opt/alt/php85/usr/bin/php
test -x "$PHP" || PHP=$(command -v php)
echo "php=$PHP"
$PHP artisan migrate --force --no-interaction
$PHP artisan optimize:clear
$PHP artisan config:cache
$PHP artisan route:cache
echo MIGRATE_OK
'

echo "===== LIVE ====="
curl -fsS --max-time 25 https://tatabu.io/ | grep -o 'index-[^"]*\.js'
curl -sS --max-time 25 -o /dev/null -w "products %{http_code}\n" -H 'Accept: application/json' https://dashboard.tatabu.io/api/products
curl -fsS --max-time 25 -o /dev/null -w "tracker %{http_code}\n" https://dashboard.tatabu.io/tracker.js
echo DONE
