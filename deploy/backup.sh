#!/usr/bin/env bash
# Backup Z-Guard: semua database (pusat + tiap perusahaan) dan file (selfie, foto, lampiran, logo).
# Dijalankan otomatis tiap hari oleh /etc/cron.daily/zguard-backup (dipasang deploy/install.sh),
# atau manual: sudo /opt/zguard/deploy/backup.sh
#
# Hasil: $ZGUARD_BACKUP_DIR (bawaan /var/backups/zguard), disimpan $ZGUARD_BACKUP_DAYS hari (bawaan 7).
#
# Salinan ke luar VPS (disarankan): isi ZGUARD_BACKUP_REMOTE di backend/.env dengan tujuan rclone,
# misalnya "gdrive:zguard-backup", setelah "rclone config" (lihat docs/Panduan_Deploy_Pemula.md langkah 8).
# Salinan di sana disimpan ZGUARD_BACKUP_REMOTE_DAYS hari (bawaan 30).
set -euo pipefail

INSTALL_DIR="${ZGUARD_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKUP_DIR="${ZGUARD_BACKUP_DIR:-/var/backups/zguard}"
KEEP_DAYS="${ZGUARD_BACKUP_DAYS:-7}"
env_value() { sed -n "s/^$1=//p" "$INSTALL_DIR/backend/.env" 2>/dev/null | tail -n 1 | tr -d '"'"'"; }
REMOTE="${ZGUARD_BACKUP_REMOTE:-$(env_value ZGUARD_BACKUP_REMOTE)}"
REMOTE_DAYS="${ZGUARD_BACKUP_REMOTE_DAYS:-$(env_value ZGUARD_BACKUP_REMOTE_DAYS)}"
REMOTE_DAYS="${REMOTE_DAYS:-30}"
STAMP="$(date +%Y-%m-%d_%H%M)"

# Daftar file compose diambil dari COMPOSE_FILE di backend/.env (mode VPS atau mode tunnel).
compose() { (cd "$INSTALL_DIR/backend" && docker compose "$@"); }

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
umask 077

db_file="$BACKUP_DIR/zguard-db-$STAMP.sql.gz"
# Database pusat dan semua database perusahaan, tanpa skema sistem MySQL: user dan password database
# server baru tetap berlaku saat dipulihkan.
# shellcheck disable=SC2016 # variabel diperluas di dalam container mysql
compose exec -T mysql sh -c \
    'dbs=$(mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SHOW DATABASES" 2>/dev/null | grep -Ev "^(mysql|sys|information_schema|performance_schema)$");
     exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --databases $dbs --single-transaction --routines --events --quick 2>/dev/null' \
    | gzip >"$db_file.tmp"
# Dump yang gagal biasanya sangat kecil dan tanpa penutup "Dump completed".
if ! gunzip -c "$db_file.tmp" | tail -n 1 | grep -q 'Dump completed'; then
    rm -f "$db_file.tmp"
    echo "$(date '+%F %T') GAGAL: dump database tidak lengkap" >&2
    exit 1
fi
mv "$db_file.tmp" "$db_file"

files_file="$BACKUP_DIR/zguard-files-$STAMP.tgz"
app_container="$(compose ps -q app)"
[ -n "$app_container" ] || { echo "$(date '+%F %T') GAGAL: container app tidak berjalan" >&2; exit 1; }
docker run --rm --volumes-from "$app_container:ro" -v "$BACKUP_DIR:/backup" alpine \
    tar czf "/backup/$(basename "$files_file")" -C /app/storage app

find "$BACKUP_DIR" -maxdepth 1 -name 'zguard-*' -mtime "+$((KEEP_DAYS - 1))" -delete

echo "$(date '+%F %T') Backup selesai:"
ls -lh "$db_file" "$files_file" | awk '{print "  " $5 "  " $9}'

[ -n "$REMOTE" ] || exit 0
if ! command -v rclone >/dev/null 2>&1; then
    echo "$(date '+%F %T') GAGAL: ZGUARD_BACKUP_REMOTE diisi tetapi rclone belum terpasang (sudo apt install -y rclone)" >&2
    exit 1
fi
if ! rclone copy "$BACKUP_DIR" "$REMOTE" --include "zguard-*-$STAMP.*"; then
    echo "$(date '+%F %T') GAGAL: salinan ke $REMOTE tidak terkirim; backup lokal tetap ada" >&2
    exit 1
fi
rclone delete "$REMOTE" --include 'zguard-*' --min-age "${REMOTE_DAYS}d" || true
echo "  Disalin ke $REMOTE (disimpan $REMOTE_DAYS hari di sana)"

