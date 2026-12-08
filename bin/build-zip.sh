#!/usr/bin/env bash
# Construit l'archive installable du plugin dans build/facture-electronique-factur-x.zip.
# Les bibliothèques sont préfixées avec php-scoper (FacturXWC\Vendor\...).
# PHP_SCOPER indique le chemin de php-scoper (composer global require humbug/php-scoper).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/build/facture-electronique-factur-x"
TMP="$ROOT/build/tmp"
SCOPER="${PHP_SCOPER:-php-scoper}"
rm -rf "$ROOT/build"
mkdir -p "$OUT" "$TMP"

cp "$ROOT/composer.json" "$ROOT/composer.lock" "$TMP/"
composer install --no-dev --prefer-dist --no-interaction --quiet --working-dir="$TMP"

FXWC_VENDOR="$TMP/vendor" "$SCOPER" add-prefix --config="$ROOT/bin/scoper.inc.php" \
	--output-dir="$OUT/lib" --working-dir="$TMP/vendor" --force --quiet
cp -r "$TMP/vendor/symfony" "$OUT/lib/symfony"
# Fichiers de développement des bibliothèques : refusés par WordPress.org.
find "$OUT/lib" -type d \( -name .git -o -name tests -o -name Tests -o -name local-tests -o -name scratches -o -name tutorial -o -name makefont -o -name doc -o -name docs -o -name samples -o -name dev-tools \) -prune -exec rm -rf {} +
find "$OUT/lib" -type f \( -name 'phpunit*' -o -name 'phpstan*' -o -name 'psalm*' -o -name '*.neon' -o -name 'Makefile' -o -name '*.sh' -o -name 'composer.json' -o -name 'composer.lock' \) -delete
find "$OUT/lib" -name '.*' -prune -exec rm -rf {} +
# Protection contre l'accès direct à chaque fichier PHP des bibliothèques.
find "$OUT/lib" -name '*.php' -print0 | xargs -0 php "$ROOT/bin/add-abspath-guard.php"

cp -r "$ROOT/facture-electronique-factur-x.php" "$ROOT/readme.txt" "$ROOT/src" "$ROOT/assets" "$ROOT/languages" "$OUT/"
# Le code du plugin utilise les noms préfixés.
find "$OUT/src" -name '*.php' -exec sed -i \
	-e 's/^use Atgp\\/use FacturXWC\\Vendor\\Atgp\\/' \
	-e 's/\\FPDF\b/\\FacturXWC\\Vendor\\FPDF/g' {} +

cat > "$OUT/composer.json" <<'JSON'
{
	"autoload": {
		"psr-4": { "FacturXWC\\": "src/" },
		"classmap": [ "lib/" ],
		"exclude-from-classmap": [ "lib/symfony/" ],
		"files": [ "lib/symfony/polyfill-mbstring/bootstrap.php" ]
	}
}
JSON
composer dump-autoload --classmap-authoritative --no-interaction --quiet --working-dir="$OUT"
find "$OUT/vendor" -name '*.php' -print0 | xargs -0 php "$ROOT/bin/add-abspath-guard.php"
rm -rf "$TMP"
find "$OUT" -name '.*' -prune -exec rm -rf {} +
cd "$ROOT/build" && zip -qr facture-electronique-factur-x.zip facture-electronique-factur-x
echo "Archive : $ROOT/build/facture-electronique-factur-x.zip"
