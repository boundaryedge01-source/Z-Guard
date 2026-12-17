#!/usr/bin/env bash
# Perbarui Z-Guard ke versi terbaru di GitHub: sudo /opt/zguard/deploy/update.sh
# Migrasi database pusat dan semua perusahaan berjalan otomatis saat server menyala lagi.
set -euo pipefail

INSTALL_DIR="${ZGUARD_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BRANCH="${ZGUARD_BRANCH:-main}"
LOG_FILE="${ZGUARD_LOG:-/var/log/zguard-update.log}"

# Daftar file compose diambil dari COMPOSE_FILE di backend/.env (mode VPS atau mode tunnel).
compose() { (cd "$INSTALL_DIR/backend" && docker compose "$@"); }

[ "$(id -u)" = "0" ] || { echo "Jalankan sebagai root: sudo $0" >&2; exit 1; }

before="$(git -C "$INSTALL_DIR" rev-parse --short HEAD)"
if [ "${ZGUARD_SKIP_PULL:-0}" != "1" ]; then
    git -C "$INSTALL_DIR" pull --ff-only --quiet origin "$BRANCH"
fi
after="$(git -C "$INSTALL_DIR" rev-parse --short HEAD)"
echo "==> Versi $before → $after"

# Versi dengan enkripsi data pribadi butuh DATA_ENCRYPTION_KEY (terpisah dari APP_KEY).
ENV_FILE="$INSTALL_DIR/backend/.env"
DATA_KEY_FILE="${ZGUARD_DATA_KEY_FILE:-/root/zguard-kunci-data.txt}"
if ! grep -Eq '^DATA_ENCRYPTION_KEY=.+' "$ENV_FILE"; then
    key="base64:$(openssl rand -base64 32)"
    if grep -q '^DATA_ENCRYPTION_KEY=' "$ENV_FILE"; then
        sed -i "s|^DATA_ENCRYPTION_KEY=.*|DATA_ENCRYPTION_KEY=$key|" "$ENV_FILE"
    else
        printf '\n# Kunci enkripsi data pribadi (AES-256), terpisah dari APP_KEY.\nDATA_ENCRYPTION_KEY=%s\n' "$key" >>"$ENV_FILE"
    fi
    (umask 077; printf 'Z-Guard — DATA_ENCRYPTION_KEY dibuat %s\nDATA_ENCRYPTION_KEY=%s\n\n' "$(date '+%Y-%m-%d %H:%M')" "$key" >>"$DATA_KEY_FILE")
    echo "==> Kunci enkripsi data baru dibuat. SALIN $DATA_KEY_FILE ke password manager, lalu hapus filenya."
fi

echo "==> Backup dulu sebelum memperbarui"
"$INSTALL_DIR/deploy/backup.sh"

echo "==> Membangun dan menyalakan ulang server (beberapa menit). Log: $LOG_FILE"
if ! compose up -d --build >>"$LOG_FILE" 2>&1; then
    tail -n 40 "$LOG_FILE" >&2
    echo "GAGAL memperbarui. Versi lama bisa dikembalikan: git -C $INSTALL_DIR checkout $before && sudo $0" >&2
    exit 1
fi

domain="$(sed -n 's/^CENTRAL_DOMAINS=\([^,]*\).*/\1/p' "$INSTALL_DIR/backend/.env")"
local_url="http://127.0.0.1/"
grep -q '^COMPOSE_FILE=.*compose\.tunnel\.yaml' "$ENV_FILE" && local_url="http://127.0.0.1:8080/" # mode Cloudflare Tunnel
for _ in $(seq 1 100); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 -H "Host: $domain" "$local_url" || true)"
    [ "$code" != "000" ] && break
    sleep 3
done
[ "$code" != "000" ] || { compose logs --tail 60 app >&2; echo "GAGAL: server tidak menyala lagi." >&2; exit 1; }

docker image prune -f >/dev/null 2>&1 || true
echo "==> Selesai. Z-Guard sudah versi terbaru ($after)."
