#!/usr/bin/env bash
# Télécharge le validateur officiel EN 16931 (schematron CII) et Saxon-HE
# dans .cache/validator, pour les tests des règles métier.
set -euo pipefail
DIR="$(cd "$(dirname "$0")/.." && pwd)/.cache/validator"
mkdir -p "$DIR"
cd "$DIR"
curl -fsSL -o en16931-cii.xslt https://raw.githubusercontent.com/ConnectingEurope/eInvoicing-EN16931/master/cii/xslt/EN16931-CII-validation.xslt
for artifact in \
  net/sf/saxon/Saxon-HE/12.5/Saxon-HE-12.5.jar \
  org/xmlresolver/xmlresolver/5.2.2/xmlresolver-5.2.2.jar \
  org/xmlresolver/xmlresolver/5.2.2/xmlresolver-5.2.2-data.jar; do
  curl -fsSLO "https://repo1.maven.org/maven2/$artifact"
done
echo "Validateur prêt dans $DIR"
