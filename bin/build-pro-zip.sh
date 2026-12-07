#!/usr/bin/env bash
# Construit l'archive de l'extension Pro dans build/facturx-woocommerce-pro.zip.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$ROOT/build"
rm -rf "$ROOT/build/facturx-woocommerce-pro" "$ROOT/build/facturx-woocommerce-pro.zip"
cp -r "$ROOT/pro" "$ROOT/build/facturx-woocommerce-pro"
cd "$ROOT/build" && zip -qr facturx-woocommerce-pro.zip facturx-woocommerce-pro
echo "Archive : $ROOT/build/facturx-woocommerce-pro.zip"
