#!/bin/bash
# Builds dist/nfsondemand-<version>.tar.gz. FOG's Plugin Management accepts
# exactly one plugin folder in an archive, so the archive holds only
# nfsondemand/ (with the server part in nfsondemand/server and the license
# and readme files copied in).
set -euo pipefail
cd "$(dirname "$0")"
VERSION="$(php -r 'include "nfsondemand/config/plugin.config.php"; echo $fog_plugin["version"];')"
HELPER_VERSION="$(grep -oP "^const VERSION = '\K[^']+" nfsondemand/server/fog-nfsondemand)"
[ "$VERSION" = "$HELPER_VERSION" ] || { echo "plugin $VERSION and helper $HELPER_VERSION differ" >&2; exit 1; }
php nfsondemand/server/tests/run-tests.php
for f in $(find nfsondemand -name '*.php') nfsondemand/server/fog-nfsondemand; do php -l "$f" >/dev/null; done
bash -n nfsondemand/server/install.sh
bash -n nfsondemand/server/uninstall.sh
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
cp -r nfsondemand "$STAGE/"
cp LICENSE README.md README.cs.md CHANGELOG.md "$STAGE/nfsondemand/"
mkdir -p dist
OUT="$PWD/dist/nfsondemand-$VERSION.tar.gz"
tar -C "$STAGE" --owner=0 --group=0 --sort=name -czf "$OUT" nfsondemand
(cd dist && sha256sum "$(basename "$OUT")" > "$(basename "$OUT").sha256")
echo "built $OUT"
cat "$OUT.sha256"
