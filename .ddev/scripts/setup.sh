#!/usr/bin/env bash
# Runs on every `ddev start`; only reinstalls when a lock file has changed.
set -euo pipefail
cd /var/www/html

mkdir -p tmp/cache tmp/log tmp/database_backups databases/sqlite

hash=$(md5sum composer.lock | cut -d' ' -f1)
if [ "$(cat vendor/.ddev-lock 2>/dev/null || true)" != "$hash" ]; then
  composer install --no-interaction --prefer-dist
  echo "$hash" > vendor/.ddev-lock
fi

hash=$(cat package-lock.json scripts/copy-assets.js | md5sum | cut -d' ' -f1)
if [ "$(cat node_modules/.ddev-lock 2>/dev/null || true)" != "$hash" ] || [ ! -d templates/default/vendor ]; then
  npm ci --no-audit --no-fund
  npm run copy-assets
  echo "$hash" > node_modules/.ddev-lock
fi

php .ddev/scripts/db.php init
