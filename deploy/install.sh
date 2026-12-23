#!/usr/bin/env bash
# Pasang Z-Guard di VPS Ubuntu/Debian dengan satu perintah:
#
#   curl -fsSL https://raw.githubusercontent.com/boundaryedge01-source/Z-Guard/main/deploy/install.sh | sudo bash
#
# Skrip menanyakan domain, email, dan perusahaan pertama, lalu:
#   memasang Docker, mengambil kode, membuat konfigurasi + password acak, menyalakan server (HTTPS otomatis),
#   membuat akun pemilik + perusahaan pertama, dan backup harian.
# Aman dijalankan ulang: konfigurasi, data, dan akun yang sudah ada tidak ditimpa.
#
# Semua pertanyaan bisa diisi lewat variabel lingkungan (untuk pemasangan otomatis), mis.
#   ZGUARD_DOMAIN=zguard.id ZGUARD_EMAIL=saya@gmail.com ZGUARD_YES=1 bash install.sh
# Lihat bagian "Pengaturan" di bawah untuk daftar lengkapnya.
set -euo pipefail

# ---------------------------------------------------------------------------
# Pengaturan (boleh diisi lewat variabel lingkungan)
# ---------------------------------------------------------------------------
REPO_URL="${ZGUARD_REPO:-https://github.com/boundaryedge01-source/Z-Guard.git}"
BRANCH="${ZGUARD_BRANCH:-main}"
INSTALL_DIR="${ZGUARD_DIR:-/opt/zguard}"
ACCOUNT_FILE="${ZGUARD_ACCOUNT_FILE:-/root/zguard-akun.txt}"
DATA_KEY_FILE="${ZGUARD_DATA_KEY_FILE:-/root/zguard-kunci-data.txt}"
LOG_FILE="${ZGUARD_LOG:-/var/log/zguard-install.log}"
DOMAIN="${ZGUARD_DOMAIN:-}"
LE_EMAIL="${ZGUARD_EMAIL:-}"
OWNER_NAME="${ZGUARD_OWNER_NAME:-}"
OWNER_EMAIL="${ZGUARD_OWNER_EMAIL:-}"
TENANT="${ZGUARD_TENANT:-}"
COMPANY="${ZGUARD_COMPANY:-}"
ADMIN_EMAIL="${ZGUARD_ADMIN_EMAIL:-}"
ASSUME_YES="${ZGUARD_YES:-0}"
SKIP_DNS_CHECK="${ZGUARD_SKIP_DNS_CHECK:-0}"
SKIP_DOCKER_INSTALL="${ZGUARD_SKIP_DOCKER_INSTALL:-0}"
SKIP_FIREWALL="${ZGUARD_SKIP_FIREWALL:-0}"
SKIP_SWAP="${ZGUARD_SKIP_SWAP:-0}"
SKIP_PULL="${ZGUARD_SKIP_PULL:-0}"
SKIP_CRON="${ZGUARD_SKIP_CRON:-0}"
# Mode Cloudflare Tunnel (server tanpa IP publik, mis. laptop dengan Ubuntu di WSL): otomatis aktif di WSL.
TUNNEL="${ZGUARD_TUNNEL:-}"

# ---------------------------------------------------------------------------
# Tampilan
# ---------------------------------------------------------------------------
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

# Baca jawaban dari keyboard, juga saat skrip dijalankan lewat "curl ... | bash".
has_tty() { [ -r /dev/tty ] && { : </dev/tty; } 2>/dev/null; }

# ask <nama-variabel> <pertanyaan> [bawaan]
ask() {
    local var="$1" prompt="$2" default="${3:-}" answer=""
    if [ -n "${!var}" ]; then
        return
    fi
    if [ "$ASSUME_YES" = "1" ] || ! has_tty; then
        [ -n "$default" ] || fail "$prompt belum diisi (atur variabel ZGUARD_* atau jalankan di terminal)."
        printf -v "$var" '%s' "$default"
        return
    fi
    while [ -z "$answer" ]; do
        if [ -n "$default" ]; then
            read -r -p "    $prompt [$default]: " answer </dev/tty || true
            answer="${answer:-$default}"
        else
            read -r -p "    $prompt: " answer </dev/tty || true
        fi
    done
    printf -v "$var" '%s' "$answer"
}

# confirm <pertanyaan> → 0 bila ya.
confirm() {
    local answer=""
    if [ "$ASSUME_YES" = "1" ] || ! has_tty; then
        return 0
    fi
    read -r -p "    $1 [y/N]: " answer </dev/tty || true
    [[ "$answer" =~ ^[YyJj] ]]
}

random_password() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-16}"; }

valid_domain() { [[ "$1" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$ ]]; }
valid_email() { [[ "$1" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; }

# Daftar file compose diambil dari COMPOSE_FILE di backend/.env (mode VPS atau mode tunnel).
compose() { (cd "$INSTALL_DIR/backend" && docker compose "$@"); }
artisan() { compose exec -T app php artisan "$@"; }

# Isi DATA_ENCRYPTION_KEY (kunci enkripsi data pribadi, terpisah dari APP_KEY) bila belum ada,
# dan simpan salinannya ke $DATA_KEY_FILE. Mengembalikan 0 bila kunci baru dibuat.
ensure_data_key() {
    local env_file="$1" key
    grep -Eq '^DATA_ENCRYPTION_KEY=.+' "$env_file" && return 1
    key="base64:$(openssl rand -base64 32)"
    if grep -q '^DATA_ENCRYPTION_KEY=' "$env_file"; then
        sed -i "s|^DATA_ENCRYPTION_KEY=.*|DATA_ENCRYPTION_KEY=$key|" "$env_file"
    else
        printf '\n# Kunci enkripsi data pribadi (AES-256), terpisah dari APP_KEY.\nDATA_ENCRYPTION_KEY=%s\n' "$key" >>"$env_file"
    fi
    (
        umask 077
        {
            echo "Z-Guard — DATA_ENCRYPTION_KEY dibuat $(date '+%Y-%m-%d %H:%M')"
            echo "Simpan baris di bawah di password manager / brankas terpisah dari backup."
            echo "Tanpa kunci ini, data pribadi pegawai dan foto di backup TIDAK BISA dibuka."
            echo "DATA_ENCRYPTION_KEY=$key"
            echo
        } >>"$DATA_KEY_FILE"
    )
    chmod 600 "$DATA_KEY_FILE"
    return 0
}

# ---------------------------------------------------------------------------
# 1. Pemeriksaan awal
# ---------------------------------------------------------------------------
printf '%s\nZ-Guard — pemasangan server%s\n' "$BOLD" "$RESET"

step "Memeriksa server"
[ "$(id -u)" = "0" ] || fail "Jalankan sebagai root: tambahkan 'sudo' di depan perintah."
if [ -r /etc/os-release ]; then
    # shellcheck disable=SC1091
    . /etc/os-release
    case "${ID:-}${ID_LIKE:-}" in
        *ubuntu* | *debian*) ok "Sistem: ${PRETTY_NAME:-$ID}" ;;
        *) fail "Skrip ini untuk Ubuntu/Debian (terdeteksi: ${PRETTY_NAME:-tidak diketahui}). Pilih Ubuntu 24.04 saat menyewa VPS." ;;
    esac
fi

IS_WSL=0
grep -qi microsoft /proc/version 2>/dev/null && IS_WSL=1
if [ -z "$TUNNEL" ]; then
    if grep -q '^COMPOSE_FILE=.*compose\.tunnel\.yaml' "$INSTALL_DIR/backend/.env" 2>/dev/null || [ "$IS_WSL" = "1" ]; then
        TUNNEL=1
    else
        TUNNEL=0
    fi
fi
if [ "$TUNNEL" = "1" ]; then
    if [ "$IS_WSL" = "1" ]; then
        ok "Mode Cloudflare Tunnel (Ubuntu di WSL, tanpa IP publik)"
    else
        ok "Mode Cloudflare Tunnel (tanpa IP publik)"
    fi
fi

if [ "$IS_WSL" = "1" ] && [ "$(ps -p 1 -o comm= 2>/dev/null)" != "systemd" ]; then
    if ! grep -q '^systemd=true' /etc/wsl.conf 2>/dev/null; then
        printf '[boot]\nsystemd=true\n' >>/etc/wsl.conf
    fi
    fail "Systemd di WSL belum aktif (baru saja diaktifkan). Tutup jendela Ubuntu, buka PowerShell, ketik: wsl --shutdown
       Lalu buka Ubuntu lagi dan jalankan perintah pemasangan yang sama."
fi

if [ "$TUNNEL" != "1" ] && command -v ss >/dev/null 2>&1; then
    busy="$(ss -Hltnp '( sport = :80 or sport = :443 )' 2>/dev/null | grep -v -e docker-proxy -e frankenphp || true)"
    if [ -n "$busy" ]; then
        printf '%s\n' "$busy" >&2
        fail "Port 80/443 sudah dipakai program lain (mis. Apache/Nginx). Matikan dulu: systemctl disable --now apache2 nginx"
    fi
fi
[ "$TUNNEL" = "1" ] || ok "Port 80 dan 443 bebas"

# ---------------------------------------------------------------------------
# 2. Pertanyaan
# ---------------------------------------------------------------------------
EXISTING_ENV="$INSTALL_DIR/backend/.env"
if [ -f "$EXISTING_ENV" ] && [ -z "$DOMAIN" ]; then
    DOMAIN="$(sed -n 's/^CENTRAL_DOMAINS=\([^,]*\).*/\1/p' "$EXISTING_ENV")"
    LE_EMAIL="${LE_EMAIL:-$(sed -n 's/^ACME_EMAIL=//p' "$EXISTING_ENV")}"
fi

step "Data pemasangan"
ask DOMAIN "Domain utama (tanpa www/https, mis. zguard.id)"
DOMAIN="$(printf '%s' "$DOMAIN" | tr '[:upper:]' '[:lower:]' | sed -e 's#^https\?://##' -e 's#/.*$##' -e 's/^www\.//')"
valid_domain "$DOMAIN" || fail "Domain '$DOMAIN' tidak valid. Contoh yang benar: zguard.id"
ask LE_EMAIL "Email Anda (untuk sertifikat HTTPS)"
valid_email "$LE_EMAIL" || fail "Email '$LE_EMAIL' tidak valid."
ask OWNER_NAME "Nama Anda (pemilik layanan)" "Pemilik"
ask OWNER_EMAIL "Email login panel pemilik" "$LE_EMAIL"
valid_email "$OWNER_EMAIL" || fail "Email '$OWNER_EMAIL' tidak valid."
ask TENANT "Kode perusahaan pertama (huruf kecil, jadi alamat <kode>.$DOMAIN)" "zeta"
[[ "$TENANT" =~ ^[a-z][a-z0-9]{1,29}$ ]] || fail "Kode '$TENANT' hanya boleh huruf kecil dan angka, diawali huruf, 2–30 karakter."
ask COMPANY "Nama perusahaan pertama" "PT. Zeta Karya CIGS"
ask ADMIN_EMAIL "Email login HR/superadmin perusahaan itu" "$OWNER_EMAIL"
valid_email "$ADMIN_EMAIL" || fail "Email '$ADMIN_EMAIL' tidak valid."

# ---------------------------------------------------------------------------
# 3. Cek DNS
# ---------------------------------------------------------------------------
step "Memeriksa DNS domain"
if [ "$TUNNEL" = "1" ]; then
    ok "Dilewati: DNS diatur otomatis oleh Cloudflare Tunnel (domain harus sudah 'Active' di Cloudflare)"
elif [ "$SKIP_DNS_CHECK" = "1" ]; then
    warn "Dilewati (ZGUARD_SKIP_DNS_CHECK=1)"
else
    server_ip="$(curl -fsS --max-time 8 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')"
    dns_ok=1
    for host in "$DOMAIN" "$TENANT.$DOMAIN"; do
        resolved="$(getent ahostsv4 "$host" 2>/dev/null | awk 'NR==1 {print $1}')"
        if [ "$resolved" = "$server_ip" ]; then
            ok "$host → $resolved"
        else
            warn "$host → ${resolved:-belum ada}, seharusnya $server_ip"
            dns_ok=0
        fi
    done
    if [ "$dns_ok" = "0" ]; then
        warn "DNS belum mengarah ke server ini. Buat record A '@' dan A '*' ke $server_ip di pengelola domain."
        warn "Server tetap bisa dipasang; HTTPS aktif sendiri setelah DNS benar (bisa beberapa menit s.d. 24 jam)."
        confirm "Lanjutkan pemasangan sekarang?" || fail "Dibatalkan. Atur DNS dulu, lalu jalankan perintah yang sama lagi."
    fi
fi

# ---------------------------------------------------------------------------
# 4. Paket sistem, Docker, firewall, swap
# ---------------------------------------------------------------------------
step "Menyiapkan paket sistem"
missing=""
for bin in git curl openssl; do
    command -v "$bin" >/dev/null 2>&1 || missing="$missing $bin"
done
if [ -n "$missing" ]; then
    apt-get update -qq
    # shellcheck disable=SC2086
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq $missing ca-certificates >/dev/null
fi
ok "git, curl, openssl siap"

if ! command -v docker >/dev/null 2>&1; then
    [ "$SKIP_DOCKER_INSTALL" = "1" ] && fail "Docker belum terpasang."
    echo "    Memasang Docker (1–3 menit)..."
    curl -fsSL https://get.docker.com | sh >/dev/null
fi
docker compose version >/dev/null 2>&1 || fail "Docker Compose tidak tersedia. Pasang ulang Docker: curl -fsSL https://get.docker.com | sh"
systemctl enable --now docker >/dev/null 2>&1 || true
ok "Docker $(docker version --format '{{.Server.Version}}' 2>/dev/null || echo siap)"

# Mode tunnel tidak membuka port apa pun ke internet, jadi firewall tidak perlu diubah.
if [ "$SKIP_FIREWALL" != "1" ] && [ "$TUNNEL" != "1" ] && command -v ufw >/dev/null 2>&1; then
    ufw allow OpenSSH >/dev/null
    ufw allow 80/tcp >/dev/null
    ufw allow 443 >/dev/null
    ufw --force enable >/dev/null
    ok "Firewall: hanya SSH, 80, dan 443 yang dibuka"
fi

# WSL mengatur swap sendiri (lewat .wslconfig di Windows).
if [ "$SKIP_SWAP" != "1" ] && [ "$IS_WSL" != "1" ] && [ -z "$(swapon --show 2>/dev/null)" ]; then
    mem_mb="$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)"
    if [ "$mem_mb" -lt 3500 ] && [ ! -e /swapfile ]; then
        fallocate -l 2G /swapfile 2>/dev/null || dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
        chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
        grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
        ok "Swap 2 GB ditambahkan (RAM ${mem_mb} MB)"
    fi
fi

# ---------------------------------------------------------------------------
# 5. Kode aplikasi
# ---------------------------------------------------------------------------
step "Mengambil kode Z-Guard ke $INSTALL_DIR"
if [ -d "$INSTALL_DIR/.git" ]; then
    if [ "$SKIP_PULL" = "1" ]; then
        warn "git pull dilewati (ZGUARD_SKIP_PULL=1)"
    else
        git -C "$INSTALL_DIR" pull --ff-only --quiet origin "$BRANCH"
    fi
else
    git clone --quiet --branch "$BRANCH" "$REPO_URL" "$INSTALL_DIR"
fi
ok "Versi $(git -C "$INSTALL_DIR" log -1 --format='%h (%cd)' --date=short)"

# ---------------------------------------------------------------------------
# 6. Konfigurasi .env (hanya dibuat sekali)
# ---------------------------------------------------------------------------
step "Konfigurasi"
ENV_FILE="$INSTALL_DIR/backend/.env"
if [ -f "$ENV_FILE" ]; then
    ok "Konfigurasi lama dipakai ($ENV_FILE), tidak ditimpa"
else
    app_key="base64:$(openssl rand -base64 32)"
    sed \
        -e "s|^APP_KEY=.*|APP_KEY=$app_key|" \
        -e "s|^APP_URL=.*|APP_URL=https://$DOMAIN|" \
        -e "s|^CENTRAL_DOMAINS=.*|CENTRAL_DOMAINS=$DOMAIN|" \
        -e "s|^ACME_EMAIL=.*|ACME_EMAIL=$LE_EMAIL|" \
        -e "s|^ZGUARD_OPERATOR_EMAIL=.*|ZGUARD_OPERATOR_EMAIL=$LE_EMAIL|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(random_password 32)|" \
        -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(random_password 32)|" \
        -e "s|^MAIL_FROM_ADDRESS=.*|MAIL_FROM_ADDRESS=\"no-reply@$DOMAIN\"|" \
        "$INSTALL_DIR/backend/.env.production.example" >"$ENV_FILE"
    chmod 600 "$ENV_FILE"
    grep -Eq '^[^#]*<[a-z-]+>' "$ENV_FILE" && fail "Masih ada nilai <...> yang belum terisi di $ENV_FILE."
    ok "Konfigurasi dibuat dengan password database dan kunci aplikasi acak"
fi
# File compose: mode VPS biasa, atau ditambah compose.tunnel.yaml (juga untuk .env lama).
compose_files="compose.production.yaml"
[ "$TUNNEL" = "1" ] && compose_files="compose.production.yaml:compose.tunnel.yaml"
if grep -q '^COMPOSE_FILE=' "$ENV_FILE"; then
    sed -i "s|^COMPOSE_FILE=.*|COMPOSE_FILE=$compose_files|" "$ENV_FILE"
else
    printf 'COMPOSE_FILE=%s\n' "$compose_files" >>"$ENV_FILE"
fi
if ensure_data_key "$ENV_FILE"; then
    ok "Kunci enkripsi data dibuat; salinannya di $DATA_KEY_FILE"
else
    ok "Kunci enkripsi data sudah ada"
fi

# ---------------------------------------------------------------------------
# 7. Jalankan server
# ---------------------------------------------------------------------------
if [ "$TUNNEL" = "1" ]; then
    step "Menghubungkan ke internet lewat Cloudflare Tunnel"
    ZGUARD_DIR="$INSTALL_DIR" ZGUARD_DOMAIN="$DOMAIN" bash "$INSTALL_DIR/deploy/tunnel.sh" \
        || fail "Cloudflare Tunnel belum siap. Perbaiki sesuai pesan di atas, lalu jalankan perintah yang sama lagi."
fi

step "Menyalakan server (pertama kali 5–10 menit)"
echo "    Progres lengkap bisa dilihat di jendela lain: tail -f $LOG_FILE"
if ! compose up -d --build >>"$LOG_FILE" 2>&1; then
    tail -n 40 "$LOG_FILE" >&2
    fail "Gagal membangun/menyalakan server. Log lengkap: $LOG_FILE"
fi
compose ps --status running --services | grep -qx app || {
    compose logs --tail 40 app >&2 || true
    fail "Container aplikasi tidak berjalan. Lihat log di atas."
}

echo "    Menunggu database dan migrasi selesai..."
LOCAL_URL="http://127.0.0.1/"
[ "$TUNNEL" = "1" ] && LOCAL_URL="http://127.0.0.1:8080/"
ready=0
for _ in $(seq 1 100); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 -H "Host: $DOMAIN" "$LOCAL_URL" || true)"
    if [ "$code" != "000" ] && [ -n "$code" ]; then
        ready=1
        break
    fi
    if [ "$(compose ps --status exited --services | grep -cx app || true)" != "0" ]; then
        break
    fi
    sleep 3
done
if [ "$ready" != "1" ]; then
    compose logs --tail 60 app >&2 || true
    fail "Server belum siap setelah 5 menit. Lihat log di atas, atau jalankan ulang skrip ini."
fi
ok "Server berjalan"

# ---------------------------------------------------------------------------
# 8. Akun pemilik dan perusahaan pertama (hanya bila belum ada)
# ---------------------------------------------------------------------------
step "Akun"
# exists <ekspresi PHP> → 0 bila benar, 1 bila salah; berhenti bila database tidak bisa dicek
# (agar akun yang sudah ada tidak pernah dibuat ulang).
exists() {
    local answer
    answer="$(artisan tinker --execute "echo ($1) ? 'ya' : 'tidak';" 2>>"$LOG_FILE" | tr -d '[:space:]' || true)"
    case "$answer" in
        *ya) return 0 ;;
        *tidak) return 1 ;;
        *) fail "Tidak bisa memeriksa database. Log: $LOG_FILE" ;;
    esac
}

created=""
if exists "App\\Models\\Owner::query()->exists()"; then
    ok "Akun pemilik sudah ada, tidak diubah"
else
    owner_password="$(random_password 14)"
    artisan zguard:owner-create "$OWNER_EMAIL" --name="$OWNER_NAME" --password="$owner_password" >/dev/null
    ok "Akun pemilik dibuat: $OWNER_EMAIL"
    created="$created
PANEL PEMILIK (mengelola semua perusahaan penyewa)
  Alamat   : https://$DOMAIN/owner
  Email    : $OWNER_EMAIL
  Password : $owner_password
"
fi

if exists "App\\Models\\Tenant::query()->whereKey('$TENANT')->exists()"; then
    ok "Perusahaan '$TENANT' sudah ada, tidak diubah"
else
    admin_password="$(random_password 14)"
    artisan zguard:tenant-create "$TENANT" "$COMPANY" --domain="$TENANT" \
        --admin-email="$ADMIN_EMAIL" --admin-password="$admin_password" >/dev/null
    ok "Perusahaan dibuat: $COMPANY ($TENANT.$DOMAIN)"
    created="$created
WEB ADMIN $COMPANY
  Alamat   : https://$TENANT.$DOMAIN/admin
  Email    : $ADMIN_EMAIL
  Password : $admin_password

APLIKASI ANDROID $COMPANY
  Alamat server (api_url) : https://$TENANT.$DOMAIN/api/v1
  Login pegawai           : NIP + password yang dibuat HR di web admin
"
fi

if [ -n "$created" ]; then
    umask 077
    {
        echo "Z-Guard — akun dibuat $(date '+%Y-%m-%d %H:%M')"
        echo "Simpan file ini baik-baik, lalu ganti password setelah login pertama."
        printf '%s' "$created"
        echo
    } >>"$ACCOUNT_FILE"
    chmod 600 "$ACCOUNT_FILE"
fi

# ---------------------------------------------------------------------------
# 9. Backup harian
# ---------------------------------------------------------------------------
if [ "$SKIP_CRON" != "1" ] && [ -d /etc/cron.daily ]; then
    cat >/etc/cron.daily/zguard-backup <<EOF
#!/bin/sh
# Backup harian Z-Guard (database + file). Dibuat oleh deploy/install.sh.
exec "$INSTALL_DIR/deploy/backup.sh" >>/var/log/zguard-backup.log 2>&1
EOF
    chmod 755 /etc/cron.daily/zguard-backup
    ok "Backup harian aktif → /var/backups/zguard (disimpan 7 hari)"
fi

# ---------------------------------------------------------------------------
# Selesai
# ---------------------------------------------------------------------------
printf '\n%s%sZ-Guard sudah terpasang.%s\n' "$GREEN" "$BOLD" "$RESET"
if [ -n "$created" ]; then
    printf '%s' "$created"
    printf '\n%sData login di atas juga disimpan di %s%s\n' "$BOLD" "$ACCOUNT_FILE" "$RESET"
    echo "Lihat lagi kapan saja dengan: cat $ACCOUNT_FILE"
else
    echo "Data login dari pemasangan pertama ada di: $ACCOUNT_FILE"
fi
cat <<EOF

Langkah berikutnya:
  0. PENTING: salin isi $DATA_KEY_FILE (DATA_ENCRYPTION_KEY) ke password manager,
     lalu hapus filenya: shred -u $DATA_KEY_FILE
     Tanpa kunci ini, backup database dan foto tidak bisa dibuka.
  1. Buka https://$TENANT.$DOMAIN/admin, login, pasang 2FA (aplikasi authenticator di HP),
     lalu isi master data dan data pegawai.
  2. Buat APK: ikuti docs/Panduan_Deploy_Pemula.md bagian "Membuat aplikasi Android".
  3. Perbarui aplikasi di kemudian hari: sudo $INSTALL_DIR/deploy/update.sh
EOF
if [ "$TUNNEL" = "1" ]; then
    cat <<EOF

Mode Cloudflare Tunnel: komputer ini adalah servernya. Biarkan tetap menyala dan terhubung internet.
  Cek koneksi tunnel: cd $INSTALL_DIR/backend && sudo docker compose logs --tail 20 cloudflared
  Panduan lengkap   : docs/Panduan_Gratis_Laptop.md
EOF
fi
