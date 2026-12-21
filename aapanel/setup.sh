#!/usr/bin/env bash
# ==============================================================
#  MyBlog CMS — skrip bantu aaPanel (opsional, via SSH sebagai root)
#
#  Pemakaian:
#    bash setup.sh blog.domainanda.com [path-zip]
#
#  Yang dilakukan:
#   1. (opsional) mengekstrak ZIP MyBlog ke /www/wwwroot/<domain>
#   2. memasang aturan URL rewrite Nginx untuk situs tersebut
#   3. mengatur kepemilikan (www:www) & izin folder
#   4. menguji dan me-reload Nginx
#  Situs & database tetap dibuat lewat panel aaPanel terlebih dahulu.
# ==============================================================
set -euo pipefail

DOMAIN="${1:-}"
ZIP="${2:-}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ -z "$DOMAIN" ]]; then
  echo "Pemakaian: bash setup.sh <domain> [file-zip]"; exit 1
fi
if [[ $EUID -ne 0 ]]; then
  echo "Jalankan sebagai root (sudo -i)."; exit 1
fi

WEBROOT="/www/wwwroot/${DOMAIN}"
REWRITE="/www/server/panel/vhost/rewrite/${DOMAIN}.conf"
NGINX_BIN="/www/server/nginx/sbin/nginx"

if [[ ! -d "$WEBROOT" ]]; then
  echo "✗ Folder $WEBROOT tidak ditemukan."
  echo "  Buat situs dulu di aaPanel: Website → Add site → domain '${DOMAIN}', PHP 8.x."
  exit 1
fi

# 1. Ekstrak paket
if [[ -n "$ZIP" ]]; then
  [[ -f "$ZIP" ]] || { echo "✗ File ZIP $ZIP tidak ada."; exit 1; }
  command -v unzip >/dev/null || { echo "Memasang unzip…"; (yum install -y unzip || apt-get install -y unzip) >/dev/null; }
  TMP="$(mktemp -d)"
  unzip -q "$ZIP" -d "$TMP"
  SRC="$TMP"; [[ -d "$TMP/myblog" ]] && SRC="$TMP/myblog"
  # Hapus halaman bawaan aaPanel (index.html, 404.html) jika ada
  rm -f "$WEBROOT/index.html" "$WEBROOT/404.html"
  # .user.ini milik aaPanel (open_basedir) dibiarkan apa adanya
  cp -a "$SRC"/. "$WEBROOT"/
  rm -rf "$TMP"
  echo "✓ File diekstrak ke $WEBROOT"
fi

[[ -f "$WEBROOT/index.php" && -d "$WEBROOT/app" ]] || { echo "✗ File MyBlog belum ada di $WEBROOT"; exit 1; }

# 2. URL rewrite (Nginx)
if [[ -d "$(dirname "$REWRITE")" ]]; then
  cp "$SCRIPT_DIR/nginx-rewrite.conf" "$REWRITE" 2>/dev/null || cp "$WEBROOT/aapanel/nginx-rewrite.conf" "$REWRITE"
  echo "✓ Aturan rewrite dipasang: $REWRITE"
else
  echo "! Folder rewrite Nginx tidak ditemukan (mungkin memakai Apache). File .htaccess sudah disertakan."
fi

# 3. Kepemilikan & izin
chown -R www:www "$WEBROOT" 2>/dev/null || true
# .user.ini dikunci (chattr +i) oleh aaPanel — lewati
find "$WEBROOT" -path "$WEBROOT/.user.ini" -prune -o -type d -exec chmod 755 {} +
find "$WEBROOT" -path "$WEBROOT/.user.ini" -prune -o -type f -exec chmod 644 {} +
echo "✓ Kepemilikan www:www, folder 755, file 644"

# 4. Reload Nginx
if [[ -x "$NGINX_BIN" ]]; then
  if "$NGINX_BIN" -t >/dev/null 2>&1; then
    "$NGINX_BIN" -s reload && echo "✓ Nginx di-reload"
  else
    echo "✗ Konfigurasi Nginx error — periksa: $NGINX_BIN -t"; exit 1
  fi
fi

echo
echo "Selesai! Buka http://${DOMAIN}/install/ untuk menjalankan wizard instalasi."
echo "Setelah selesai, hapus folder install/:  rm -rf ${WEBROOT}/install"
