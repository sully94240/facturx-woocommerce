#!/usr/bin/env bash
# Construit l'archive de l'extension Pro dans build/facture-electronique-factur-x-pro.zip.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$ROOT/build"
rm -rf "$ROOT/build/facture-electronique-factur-x-pro" "$ROOT/build/facture-electronique-factur-x-pro.zip"
cp -r "$ROOT/pro" "$ROOT/build/facture-electronique-factur-x-pro"
cd "$ROOT/build" && zip -qr facture-electronique-factur-x-pro.zip facture-electronique-factur-x-pro
echo "Archive : $ROOT/build/facture-electronique-factur-x-pro.zip"
