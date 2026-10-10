#!/usr/bin/env bash
# Builds release/alu-adams-<date>.zip for upload to cPanel (see docs/02-TECH-STACK.md §7).
# Production dependencies are installed inside Docker so the zip contains a ready vendor/ folder.
set -euo pipefail
cd "$(dirname "$0")/.."

STAMP=$(date +%Y%m%d-%H%M)
OUT="release/alu-adams-$STAMP.zip"
mkdir -p release

docker compose exec -T app composer install --no-dev --optimize-autoloader --no-interaction >/dev/null
zip -qr "$OUT" . \
  -x ".git/*" ".env" "release/*" "docker/*" "docker-compose.yml" "Dockerfile" "docs/*" "tests/*" \
     "storage/uploads/*" "storage/logs/*" "storage/cache/*" "storage/exports/*" "storage/tmp/*" "*.DS_Store" \
     "google-drive/*" "database/seeds/*" "bin/seed-*.php"
# Keep the empty storage folders (with .gitkeep) so the app can write to them.
zip -q "$OUT" storage/*/.gitkeep
# Restore dev dependencies for local work.
docker compose exec -T app composer install --no-interaction >/dev/null

echo "Built $OUT ($(du -h "$OUT" | cut -f1))"
echo "Upload, extract outside public_html, point the domain to /public, create .env, then run: php bin/install.php"
