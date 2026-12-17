#!/usr/bin/env bash
# Nyalakan demo Z-Guard di GitHub Codespaces: server lengkap + data contoh + link publik https untuk presentasi.
# Dijalankan otomatis setiap codespace menyala (.devcontainer/devcontainer.json); boleh juga manual:
#   bash deploy/codespaces-demo.sh
# Aman dijalankan ulang: konfigurasi, akun, dan data yang sudah ada tidak ditimpa.
# Panduan: docs/Demo_Codespaces.md. Untuk produksi pakai deploy/install.sh di VPS + domain sendiri.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKEND="$ROOT/backend"
ENV_FILE="$BACKEND/.env"
ACCOUNT_FILE="$ROOT/DEMO-AKUN.txt"
LOG_FILE="${ZGUARD_LOG:-/tmp/zguard-demo.log}"
TENANT="zeta"
COMPANY="PT. Zeta Karya CIGS"

if [ -t 1 ]; then
    BOLD=$'\e[1m'; GREEN=$'\e[32m'; YELLOW=$'\e[33m'; RED=$'\e[31m'; RESET=$'\e[0m'
else
    BOLD=''; GREEN=''; YELLOW=''; RED=''; RESET=''
fi
step() { printf '\n%s==> %s%s\n' "$BOLD" "$1" "$RESET"; }
ok() { printf '%s    ✔ %s%s\n' "$GREEN" "$1" "$RESET"; }
warn() { printf '%s    ! %s%s\n' "$YELLOW" "$1" "$RESET"; }
fail() {
    printf '\n%sGAGAL: %s%s\n' "$RED" "$1" "$RESET" >&2
    exit 1
}
random_password() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-16}"; }
compose() { (cd "$BACKEND" && docker compose "$@"); }
artisan() { compose exec -T app php artisan "$@"; }

[ -n "${CODESPACE_NAME:-}" ] || fail "Skrip ini khusus GitHub Codespaces. Untuk server sungguhan pakai deploy/install.sh."
FORWARDING_DOMAIN="${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
TENANT_HOST="$CODESPACE_NAME-8080.$FORWARDING_DOMAIN"
CENTRAL_HOST="$CODESPACE_NAME-8081.$FORWARDING_DOMAIN"

printf '%s\nZ-Guard — menyalakan demo (pertama kali 10–15 menit, berikutnya ±1 menit)%s\n' "$BOLD" "$RESET"
echo "    Jangan tutup jendela ini sampai muncul tulisan DEMO Z-GUARD SIAP."

step "Menunggu Docker"
for _ in $(seq 1 60); do
    docker info >/dev/null 2>&1 && break
    sleep 2
done
docker info >/dev/null 2>&1 || fail "Docker belum menyala. Tutup tab ini lalu buka codespace lagi."
ok "Docker siap"

step "Konfigurasi"
if [ -f "$ENV_FILE" ]; then
    ok "Konfigurasi lama dipakai"
else
    sed \
        -e "s|^COMPOSE_FILE=.*|COMPOSE_FILE=compose.production.yaml:compose.codespaces.yaml|" \
        -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
        -e "s|^DATA_ENCRYPTION_KEY=.*|DATA_ENCRYPTION_KEY=base64:$(openssl rand -base64 32)|" \
        -e "s|^REQUIRE_MFA=.*|REQUIRE_MFA=false|" \
        -e "s|^APP_URL=.*|APP_URL=https://$CENTRAL_HOST|" \
        -e "s|^CENTRAL_DOMAINS=.*|CENTRAL_DOMAINS=$CENTRAL_HOST|" \
        -e "s|^ACME_EMAIL=.*|ACME_EMAIL=demo@zguard.demo|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(random_password 32)|" \
        -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(random_password 32)|" \
        -e "s|^MAIL_FROM_ADDRESS=.*|MAIL_FROM_ADDRESS=\"no-reply@zguard.demo\"|" \
        "$BACKEND/.env.production.example" >"$ENV_FILE"
    chmod 600 "$ENV_FILE"
    grep -Eq '^[^#]*<[a-z-]+>' "$ENV_FILE" && fail "Masih ada nilai <...> yang belum terisi di $ENV_FILE."
    ok "Konfigurasi demo dibuat (2FA dimatikan agar presentasi lancar; di produksi 2FA wajib)"
fi

step "Menyalakan server"
echo "    Progres lengkap: tail -f $LOG_FILE"
if ! compose up -d --build >>"$LOG_FILE" 2>&1; then
    tail -n 40 "$LOG_FILE" >&2
    fail "Server gagal dibangun/dinyalakan. Log: $LOG_FILE"
fi
ready=0
for _ in $(seq 1 100); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 -H "Host: $CENTRAL_HOST" http://127.0.0.1:8081/ || true)"
    if [ "$code" != "000" ] && [ -n "$code" ]; then
        ready=1
        break
    fi
    sleep 3
done
[ "$ready" = "1" ] || { compose logs --tail 60 app >&2 || true; fail "Server belum siap setelah 5 menit. Jalankan lagi: bash deploy/codespaces-demo.sh"; }
ok "Server berjalan"

step "Akun dan data contoh"
if artisan tenants:list 2>>"$LOG_FILE" | grep -qw "$TENANT"; then
    ok "Perusahaan demo sudah ada, tidak diubah"
else
    owner_password="$(random_password 12)"
    admin_password="$(random_password 12)"
    artisan zguard:owner-create pemilik@zguard.demo --name="Pemilik Z-Guard" --password="$owner_password" >>"$LOG_FILE" 2>&1 \
        || fail "Gagal membuat akun pemilik. Log: $LOG_FILE"
    artisan zguard:tenant-create "$TENANT" "$COMPANY" --domain="$TENANT_HOST" \
        --admin-email=admin@zguard.demo --admin-name="Admin HR" --admin-password="$admin_password" >>"$LOG_FILE" 2>&1 \
        || fail "Gagal membuat perusahaan demo. Log: $LOG_FILE"
    artisan zguard:demo-data "$TENANT" >>"$LOG_FILE" 2>&1 || fail "Gagal mengisi data contoh. Log: $LOG_FILE"
    umask 077
    cat >"$ACCOUNT_FILE" <<EOF
Z-GUARD — AKUN DEMO (GitHub Codespaces), dibuat $(date '+%Y-%m-%d %H:%M')
Link hanya hidup selama codespace ini menyala. Data di sini contoh, bukan data sungguhan.

WEB ADMIN $COMPANY (HR, absensi, penggajian, keuangan, aset)
  Link     : https://$TENANT_HOST/admin
  Email    : admin@zguard.demo
  Password : $admin_password

PANEL PEMILIK (mengelola perusahaan penyewa, masa sewa, kuota)
  Link     : https://$CENTRAL_HOST/owner
  Email    : pemilik@zguard.demo
  Password : $owner_password

APLIKASI ANDROID
  Alamat server (isi "api_url" saat Build APK di GitHub Actions):
    https://$TENANT_HOST/api/v1
  Login pegawai : NIP A0225 (anggota)       password: password
                  NIP A0100 (Danru/atasan)  password: password
EOF
    ok "Perusahaan demo + data contoh dibuat"
fi

step "Membuka link untuk umum"
public=0
for _ in 1 2 3 4 5; do
    if gh codespace ports visibility 8080:public 8081:public -c "$CODESPACE_NAME" >>"$LOG_FILE" 2>&1; then
        public=1
        break
    fi
    sleep 5
done
if [ "$public" = "1" ]; then
    ok "Port 8080 dan 8081 bisa dibuka siapa pun yang punya link"
else
    warn "Belum bisa otomatis. Buka tab PORTS di bawah → klik kanan port 8080 → Port Visibility → Public (ulangi untuk 8081)."
fi

printf '\n%s%s========================== DEMO Z-GUARD SIAP ==========================%s\n' "$GREEN" "$BOLD" "$RESET"
cat "$ACCOUNT_FILE"
printf '%s=======================================================================%s\n' "$GREEN" "$RESET"
echo "Data di atas juga ada di file DEMO-AKUN.txt (daftar file di kiri)."
