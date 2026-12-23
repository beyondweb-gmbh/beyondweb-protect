#!/usr/bin/env bash
# Baut die Release-ZIP: dist/beyondweb-protect-<version>.zip plus SHA-256-Datei und update.json.
# update.json liest das Modul «update» auf den Websites (Version, Pruefsumme, automatisch ja/nein).
# AUTO=true: Websites installieren die Version selbst. Ohne Angabe nur als Update angeboten.
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION="${1:?Version angeben, z. B. 1.0.3}"
AUTO="${AUTO:-false}"

[[ "$AUTO" == "true" || "$AUTO" == "false" ]] || { echo "AUTO muss true oder false sein, nicht ${AUTO}"; exit 1; }

grep -Eq "^ \* Version:\s+${VERSION}$" beyondweb-protect/beyondweb-protect.php \
  || { echo "Version im Plugin-Kopf passt nicht zu ${VERSION}"; exit 1; }
grep -q "define( 'BW_PROTECT_VERSION', '${VERSION}' );" beyondweb-protect/beyondweb-protect.php \
  || { echo "BW_PROTECT_VERSION passt nicht zu ${VERSION}"; exit 1; }
REQUIRES="$(sed -nE 's/^ \* Requires at least:\s+([0-9.]+)$/\1/p' beyondweb-protect/beyondweb-protect.php)"
REQUIRES_PHP="$(sed -nE 's/^ \* Requires PHP:\s+([0-9.]+)$/\1/p' beyondweb-protect/beyondweb-protect.php)"

find beyondweb-protect -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

rm -rf dist && mkdir dist
zip -rqX "dist/beyondweb-protect-${VERSION}.zip" beyondweb-protect
( cd dist && sha256sum "beyondweb-protect-${VERSION}.zip" > "beyondweb-protect-${VERSION}.zip.sha256" )
SHA256="$(cut -d' ' -f1 "dist/beyondweb-protect-${VERSION}.zip.sha256")"
printf '{"version":"%s","sha256":"%s","auto":%s,"requires":"%s","requires_php":"%s"}\n' \
  "$VERSION" "$SHA256" "$AUTO" "$REQUIRES" "$REQUIRES_PHP" > dist/update.json
cat "dist/beyondweb-protect-${VERSION}.zip.sha256" dist/update.json
