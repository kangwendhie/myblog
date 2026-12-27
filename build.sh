#!/usr/bin/env bash
# Membangun paket ZIP siap-upload untuk aaPanel: dist/myblog-cms-<versi>.zip
set -euo pipefail
cd "$(dirname "$0")"
VERSION="$(grep -oP "const MB_VERSION = '\K[^']+" cms/app/bootstrap.php)"
OUT="dist/myblog-cms-${VERSION}.zip"
BUILD="dist/.build"

if command -v php >/dev/null; then
  echo "• Memeriksa sintaks PHP…"
  find cms -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
fi

rm -rf "$BUILD" && mkdir -p "$BUILD"
rsync -a --exclude 'app/config.php' --exclude 'storage/installed.lock' --exclude 'storage/logs/*.log' \
      --exclude 'uploads/20*' \
      --exclude 'storage/backups/*.zip' --exclude 'storage/import/[!.]*' cms/ "$BUILD/"
mkdir -p "$BUILD/aapanel"
cp aapanel/nginx-rewrite.conf aapanel/setup.sh "$BUILD/aapanel/"
cp README.md "$BUILD/PANDUAN-INSTALASI.md"

rm -f "$OUT"
(cd "$BUILD" && zip -qr -X "../$(basename "$OUT")" . -x '.DS_Store')
rm -rf "$BUILD"
( cd dist && sha256sum "$(basename "$OUT")" > "$(basename "$OUT").sha256" )
echo "✓ Paket dibuat: $OUT ($(du -h "$OUT" | cut -f1))"
