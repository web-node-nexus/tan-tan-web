#!/usr/bin/env bash
# Run on the live server: bash scripts/deploy-chat-fix.sh
set -euo pipefail
cd /var/www/tan-tan-web
git fetch origin main
git pull origin main
php artisan optimize:clear
php artisan optimize
echo "---- health ----"
curl -sS http://127.0.0.1/api/v1/health || curl -sS http://tantan.94.103.163.218.nip.io/api/v1/health
echo
echo "Expect release to match latest main (chat realtime false)."
git rev-parse --short HEAD
