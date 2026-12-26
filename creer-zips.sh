#!/usr/bin/env bash
# Recrée le dossier zip/ : un ZIP installable par extension.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/plugins"
rm -f ../zip/*.zip
for d in */; do
  n="${d%/}"; v="$(sed -n 's/^.*Version: *\([0-9][0-9.]*\).*$/\1/p' "$n/$n.php" | head -n 1)"
  zip -qrX "../zip/$n-$v.zip" "$n"
done
(cd ../zip && sha256sum ./*.zip > SHA256SUMS)
