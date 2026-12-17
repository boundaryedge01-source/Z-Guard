#!/usr/bin/env bash
# Hubungkan Z-Guard ke internet lewat Cloudflare Tunnel, untuk server tanpa IP publik (laptop/PC di rumah,
# Ubuntu di WSL). Dipanggil otomatis oleh deploy/install.sh dalam mode tunnel; boleh juga dijalankan sendiri:
#   sudo ZGUARD_DOMAIN=zetaguard.dpdns.org /opt/zguard/deploy/tunnel.sh
#
# Syarat: domain sudah ditambahkan ke akun Cloudflare (paket Free) dan statusnya "Active".
# Langkahnya (semua lewat image cloudflared, tanpa memasang paket):
#   1. login ke Cloudflare: buka alamat yang ditampilkan, pilih domain Anda (sekali saja);
#   2. buat tunnel "zguard" (atau pakai yang sudah ada);
#   3. arahkan <domain> dan *.<domain> ke tunnel (DNS diatur otomatis);
#   4. tulis backend/cloudflared/config.yml untuk container cloudflared (compose.tunnel.yaml).
# Aman dijalankan ulang: langkah yang sudah selesai dilewati.
set -euo pipefail

INSTALL_DIR="${ZGUARD_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
ENV_FILE="$INSTALL_DIR/backend/.env"
CF_DIR="$INSTALL_DIR/backend/cloudflared"
# Samakan dengan image service cloudflared di backend/compose.tunnel.yaml.
CF_IMAGE="${ZGUARD_CLOUDFLARED_IMAGE:-cloudflare/cloudflared:2026.12.1}"
CF_UID=65532 # user "nonroot" di image cloudflared
TUNNEL_NAME="${ZGUARD_TUNNEL_NAME:-zguard}"
SKIP_LOGIN="${ZGUARD_TUNNEL_SKIP_LOGIN:-0}" # hanya untuk uji otomatis: tulis konfigurasi tiruan
DOMAIN="${ZGUARD_DOMAIN:-}"

ok() { printf '    ✔ %s\n' "$1"; }
fail() {
    printf '\nGAGAL: %s\n' "$1" >&2
    exit 1
}

[ "$(id -u)" = "0" ] || fail "Jalankan sebagai root: sudo $0"
command -v docker >/dev/null 2>&1 || fail "Docker belum terpasang. Jalankan deploy/install.sh dulu."
if [ -z "$DOMAIN" ] && [ -f "$ENV_FILE" ]; then
    DOMAIN="$(sed -n 's/^CENTRAL_DOMAINS=\([^,]*\).*/\1/p' "$ENV_FILE")"
fi
[ -n "$DOMAIN" ] || fail "Domain belum diisi. Contoh: sudo ZGUARD_DOMAIN=zetaguard.dpdns.org $0"

mkdir -p "$CF_DIR"
chown "$CF_UID:$CF_UID" "$CF_DIR"
chmod 700 "$CF_DIR"

cf() { docker run --rm -v "$CF_DIR:/home/nonroot/.cloudflared" "$CF_IMAGE" "$@"; }

write_config() {
    local id="$1"
    umask 077
    cat >"$CF_DIR/config.yml" <<EOF
# Dibuat oleh deploy/tunnel.sh. Semua alamat domain diteruskan ke container app (HTTP di jaringan Docker).
tunnel: $id
credentials-file: /etc/cloudflared/tunnel.json
ingress:
  - hostname: $DOMAIN
    service: http://app:80
  - hostname: "*.$DOMAIN"
    service: http://app:80
  - service: http_status:404
EOF
    chown "$CF_UID:$CF_UID" "$CF_DIR/config.yml"
    chmod 600 "$CF_DIR/config.yml"
}

if [ "$SKIP_LOGIN" = "1" ]; then
    id="00000000-0000-0000-0000-000000000000"
    (umask 077; printf '{"AccountTag":"uji","TunnelSecret":"dWppdWppdWppdWppdWppdWppdWppdWppdWppdWo=","TunnelID":"%s"}\n' "$id" >"$CF_DIR/tunnel.json")
    chown "$CF_UID:$CF_UID" "$CF_DIR/tunnel.json"
    write_config "$id"
    ok "Konfigurasi tunnel tiruan ditulis (ZGUARD_TUNNEL_SKIP_LOGIN=1)"
    exit 0
fi

# Sudah lengkap untuk domain yang sama → tidak perlu apa-apa.
if [ -s "$CF_DIR/tunnel.json" ] && [ -f "$CF_DIR/config.yml" ] && grep -q "hostname: $DOMAIN\$" "$CF_DIR/config.yml" \
    && ! grep -q '^tunnel: 00000000-' "$CF_DIR/config.yml"; then
    ok "Cloudflare Tunnel sudah diatur untuk $DOMAIN"
    exit 0
fi

echo "    Mengunduh cloudflared (sekali saja)..."
docker pull -q "$CF_IMAGE" >/dev/null

# 1. Login (menyimpan cert.pem, izin mengatur tunnel + DNS untuk domain yang dipilih).
if [ ! -s "$CF_DIR/cert.pem" ]; then
    cat <<EOF

    ==================================================================================
    LOGIN CLOUDFLARE
    Sebentar lagi muncul alamat https://dash.cloudflare.com/argotunnel?...
      1. Salin alamat itu (blok dengan mouse, lalu klik kanan), buka di browser.
      2. Login ke Cloudflare, klik domain $DOMAIN, lalu klik "Authorize".
      3. Kembali ke jendela ini; pemasangan berlanjut sendiri.
    ==================================================================================

EOF
    cf tunnel login || fail "Login Cloudflare gagal atau waktu habis. Jalankan perintah yang sama lagi."
    [ -s "$CF_DIR/cert.pem" ] || fail "Login Cloudflare belum selesai (cert.pem tidak ada). Jalankan perintah yang sama lagi."
    chmod 600 "$CF_DIR/cert.pem"
fi
ok "Terhubung ke akun Cloudflare"

# 2. Tunnel: pakai yang sudah ada (mis. pasang ulang), atau buat baru.
uuid() { grep -o "\"$1\": *\"[0-9a-f-]*\"" | head -n 1 | grep -o '[0-9a-f-]\{36\}' || true; }
id="$(cf tunnel list --name "$TUNNEL_NAME" --output json 2>/dev/null | uuid id)"
if [ -z "$id" ]; then
    cf tunnel create --credentials-file /home/nonroot/.cloudflared/tunnel.json "$TUNNEL_NAME" >/dev/null \
        || fail "Gagal membuat tunnel '$TUNNEL_NAME' di Cloudflare."
    id="$(uuid TunnelID <"$CF_DIR/tunnel.json")"
    ok "Tunnel '$TUNNEL_NAME' dibuat"
else
    if [ ! -s "$CF_DIR/tunnel.json" ] || ! grep -q "$id" "$CF_DIR/tunnel.json"; then
        cf tunnel token --cred-file /home/nonroot/.cloudflared/tunnel.json "$id" >/dev/null \
            || fail "Gagal mengambil kredensial tunnel '$TUNNEL_NAME'."
    fi
    ok "Tunnel '$TUNNEL_NAME' sudah ada, dipakai lagi"
fi
[ -n "$id" ] || fail "ID tunnel tidak ditemukan."
chmod 600 "$CF_DIR/tunnel.json"

# 3. DNS: domain utama (panel pemilik) dan semua subdomain (perusahaan penyewa).
for host in "$DOMAIN" "*.$DOMAIN"; do
    cf tunnel route dns --overwrite-dns "$id" "$host" >/dev/null 2>&1 \
        || fail "Gagal mengatur DNS $host. Pastikan domain $DOMAIN sudah 'Active' di Cloudflare dan dipilih saat login."
    ok "DNS $host → tunnel"
done

# 4. Konfigurasi container cloudflared.
write_config "$id"
ok "Konfigurasi tunnel ditulis ($CF_DIR/config.yml)"
