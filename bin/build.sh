#!/usr/bin/env bash
# Build an installable zip (with vendor/) in dist/: upload it via Plugins > Add New > Upload.
set -euo pipefail
cd "$(dirname "$0")/.."
slug="xinc-pw-gift-card-addons"
version="$(sed -n 's/^ \* Version: *//p' "$slug.php" | head -1)"
composer install --no-dev --optimize-autoloader --no-interaction
rm -rf dist && mkdir -p "dist/$slug"
rsync -a --exclude dist --exclude bin --exclude .git --exclude .gitignore --exclude 'composer.*' ./ "dist/$slug/"
(cd dist && zip -qr "$slug-$version.zip" "$slug" && rm -rf "$slug")
echo "dist/$slug-$version.zip"
