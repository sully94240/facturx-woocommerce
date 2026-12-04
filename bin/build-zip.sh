#!/usr/bin/env bash
# Construit l'archive installable du plugin dans build/facturx-woocommerce.zip.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/build/facturx-woocommerce"
rm -rf "$ROOT/build"
mkdir -p "$OUT"
cp -r "$ROOT/facturx-woocommerce.php" "$ROOT/readme.txt" "$ROOT/composer.json" "$ROOT/composer.lock" "$ROOT/src" "$ROOT/assets" "$ROOT/languages" "$OUT/"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --working-dir="$OUT"
find "$OUT/vendor" -type d \( -name .git -o -name tests -o -name Tests -o -name doc -o -name samples -o -name dev-tools \) -prune -exec rm -rf {} +
rm "$OUT/composer.json" "$OUT/composer.lock"
cd "$ROOT/build" && zip -qr facturx-woocommerce.zip facturx-woocommerce
echo "Archive : $ROOT/build/facturx-woocommerce.zip"
