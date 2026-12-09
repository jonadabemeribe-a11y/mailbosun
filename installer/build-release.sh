#!/bin/bash
# Builds dist/mailbosun.tgz (+ .sha256): the file install.sh downloads. Run from the project folder on a
# machine with PHP 8.3+ and Composer. Servers often have no Composer, so the release carries vendor/
# (without development packages). The screen's styles are already in public/ (Filament), so no Node build.
#
#   bash installer/build-release.sh
#
# Only files git knows about (committed or new, not ignored) go in: never .env, the local database or tests.
set -euo pipefail
cd "$(dirname "$0")/.."
# COMPOSER_BIN may hold a command with arguments, e.g. "php /path/composer.phar".
COMPOSER="${COMPOSER_BIN:-composer}"
VERSION=$(git describe --tags --always --dirty 2>/dev/null || date +%Y%m%d)
STAGE=$(mktemp -d); trap 'rm -rf "$STAGE"' EXIT
echo "Building MailBosun $VERSION"

git ls-files -z --cached --others --exclude-standard \
  | grep -zvE '^(tests/|\.env|database/.*\.sqlite|phpunit\.xml|\.github/|node_modules/|AGENTS\.md|CLAUDE\.md|\.npmrc)' \
  | xargs -0 -I{} cp --parents {} "$STAGE"/

(cd "$STAGE" && $COMPOSER install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)
echo "$VERSION" > "$STAGE/VERSION"
rm -rf "$STAGE"/storage/logs/* "$STAGE"/storage/framework/{cache,sessions,views}/* "$STAGE"/bootstrap/cache/*.php 2>/dev/null || true

mkdir -p dist
tar -czf dist/mailbosun.tgz -C "$STAGE" .
cp installer/install.sh dist/install.sh
(cd dist && sha256sum mailbosun.tgz > mailbosun.tgz.sha256)
echo "dist/mailbosun.tgz ($(du -h dist/mailbosun.tgz | cut -f1)), sha256 $(cut -c1-12 dist/mailbosun.tgz.sha256)..."
echo "Publish dist/install.sh, dist/mailbosun.tgz and its .sha256 on a GitHub release; install.sh fetches releases/latest/download/mailbosun.tgz."
