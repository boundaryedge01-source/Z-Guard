#!/usr/bin/env bash
# shellcheck disable=SC2016 # kode PHP dan password berisi $ sengaja dalam kutip tunggal
# Uji menyeluruh skrip Vercel tanpa akun sungguhan: PostgreSQL (wajib TLS, seperti Supabase) dan server S3 di
# Docker, API dan CLI
# Vercel tiruan, lalu siapkan.sh (dua kali), deploy.sh (build asli di amazonlinux:2023), dan hasil build
# dinyalakan dengan PHP runtime Vercel. Dipakai workflow "Uji Vercel"; butuh php, composer, node + vercel,
# python3, openssl, curl, dan docker.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
UJI="$ROOT/deploy/vercel/uji"
WORK="${RUNNER_TEMP:-/tmp}/altera-uji-vercel"
TOKEN=tokenuji123
API_PORT=9911
rm -rf "$WORK"
mkdir -p "$WORK/tls" "$WORK/s3/altera-privat" "$WORK/s3/altera-publik"

say() { printf '\n== %s\n' "$*"; }
cek() {
    # cek "keterangan" kondisi...
    local label="$1"
    shift
    if "$@"; then echo "  OK    $label"; else echo "  GAGAL $label"; exit 1; fi
}

cleanup() {
    docker rm -f altera-uji-pg altera-uji-s3 altera-uji-php >/dev/null 2>&1 || true
    [ -n "${API_PID:-}" ] && kill "$API_PID" 2>/dev/null || true
}
trap cleanup EXIT

say "PostgreSQL dengan TLS wajib (seperti Supabase)"
PG_PORT=54322
(
    cd "$WORK/tls"
    openssl req -x509 -newkey rsa:2048 -nodes -keyout server.key -out server.pem -days 2 -subj "/CN=localhost" 2>/dev/null
    printf 'local all all trust\nhostssl all all 0.0.0.0/0 scram-sha-256\nhostnossl all all 0.0.0.0/0 reject\n' > pg_hba.conf
    chmod 644 ./*
)
docker run -d --name altera-uji-pg -p "127.0.0.1:$PG_PORT:5432" -e POSTGRES_PASSWORD=superuji -v "$WORK/tls:/tls:ro" \
    postgres:17 bash -c 'install -o postgres -m 600 /tls/server.key /tls/server.pem /var/lib/postgresql/ &&
        exec docker-entrypoint.sh postgres -c ssl=on -c ssl_cert_file=/var/lib/postgresql/server.pem \
            -c ssl_key_file=/var/lib/postgresql/server.key -c hba_file=/tls/pg_hba.conf' >/dev/null
for _ in $(seq 1 60); do docker exec altera-uji-pg pg_isready -U postgres -q 2>/dev/null && break; sleep 1; done
sleep 2
# Seperti Supabase: pengguna "postgres.<project-ref>" bukan superuser, hanya boleh membuat schema.
docker exec altera-uji-pg psql -q -U postgres -c "CREATE ROLE \"postgres.abcdefghijklmnop\" LOGIN PASSWORD 'RahasiaDb123'" \
    -c "GRANT CREATE ON DATABASE postgres TO \"postgres.abcdefghijklmnop\""
pg_konek() {
    php -r 'new PDO("pgsql:host=127.0.0.1;port='"$PG_PORT"';dbname=postgres;sslmode=".$argv[1], "postgres.abcdefghijklmnop", "RahasiaDb123");' "$1" 2>/dev/null
}
cek "koneksi dengan TLS diterima" pg_konek require
tanpa_tls_ditolak() { ! pg_konek disable; }
cek "koneksi tanpa TLS ditolak" tanpa_tls_ditolak

say "Server S3 (pengganti Supabase Storage)"
docker run -d --name altera-uji-s3 --network host -v "$WORK/s3:/data" rclone/rclone:1.68 \
    serve s3 --auth-key kunciuji,rahasiauji --addr 127.0.0.1:9000 /data >/dev/null
for _ in $(seq 1 30); do curl -s -o /dev/null http://127.0.0.1:9000/ && break; sleep 1; done

say "API Vercel tiruan"
python3 "$UJI/api_tiruan.py" "$API_PORT" "$TOKEN" 2> "$WORK/api.log" &
API_PID=$!
sleep 1

ALTERA_ENV="$(cat <<'EOF'
# Isian uji
ALTERA_NAMA=altera-uji
ZGUARD_OPERATOR_NAME="Budi O'Neil"
ZGUARD_OPERATOR_EMAIL=pemilik@contoh.id
ALTERA_OWNER_PASSWORD=RahasiaPemilik123
ALTERA_ADMIN_EMAIL=admin@zetakarya.co.id
ALTERA_ADMIN_PASSWORD='Rahasia$Admin123'
SUPABASE_PROJECT_REF=abcdefghijklmnop
SUPABASE_DB_HOST=aws-0-ap-southeast-1.pooler.supabase.com
SUPABASE_DB_PASSWORD=RahasiaDb123
SUPABASE_S3_REGION=us-east-1
SUPABASE_S3_KEY=kunciuji
SUPABASE_S3_SECRET=rahasiauji
EOF
)"
export ALTERA_REZA_PASSWORD="RahasiaReza12345"
export ALTERA_ENV VERCEL_TOKEN="$TOKEN" VERCEL_API="http://127.0.0.1:$API_PORT" VERCEL_BIN="$UJI/vercel_tiruan.sh"
export SUPABASE_DB_HOST_OVERRIDE=127.0.0.1 SUPABASE_DB_PORT_OVERRIDE="$PG_PORT" SUPABASE_URL_OVERRIDE=http://127.0.0.1:9000 SUPABASE_S3_ENDPOINT_OVERRIDE=http://127.0.0.1:9000
export RUNNER_TEMP="$WORK/runner" GITHUB_ACTIONS="${GITHUB_ACTIONS:-true}"
env_vercel() { curl -fsS "$VERCEL_API/_env/altera-uji"; }
val() { python3 -c 'import json, sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

say "siapkan.sh (pertama)"
bash "$ROOT/deploy/vercel/siapkan.sh" > "$WORK/siapkan1.log" 2>&1 || { cat "$WORK/siapkan1.log"; exit 1; }
grep -v '::add-mask::' "$WORK/siapkan1.log" | grep -E '^(Proyek|  dibuat|Variabel|Alamat|Perusahaan|Data contoh|Akun)' || true
key1="$(env_vercel | val DATA_ENCRYPTION_KEY)"
cek "backend/.env dihapus setelah selesai" test ! -e "$ROOT/backend/.env"
bersih() {
    # Tidak ada rahasia (dicari sebagai teks biasa) di luar baris ::add-mask::.
    ! grep -v '::add-mask::' "$1" | grep -qF -e RahasiaPemilik123 -e 'Rahasia$Admin123' -e RahasiaDb123 -e rahasiauji -e RahasiaReza12345 \
        -e pemilik@contoh.id -e "$key1"
}
cek "log tidak memuat password, email, atau kunci" bersih "$WORK/siapkan1.log"
tabel() { docker exec altera-uji-pg psql -tAq -U postgres -c "SELECT count(*) FROM information_schema.tables WHERE table_schema = '$1'"; }
cek "tidak ada tabel di schema public (diekspos Data API Supabase)" test "$(tabel public)" = 0
cek "tabel pusat di schema altera" test "$(tabel altera)" -gt 0
cek "tabel perusahaan di schema tenant_zeta" test "$(tabel tenant_zeta)" -gt 0
cek "nama dengan tanda petik tersimpan utuh" test "$(env_vercel | val ZGUARD_OPERATOR_NAME)" = "Budi O'Neil"

say "siapkan.sh (diulang: tidak boleh mengganti kunci atau data)"
bash "$ROOT/deploy/vercel/siapkan.sh" > "$WORK/siapkan2.log" 2>&1 || { cat "$WORK/siapkan2.log"; exit 1; }
cek "DATA_ENCRYPTION_KEY tidak berubah" test "$(env_vercel | val DATA_ENCRYPTION_KEY)" = "$key1"
cek "perusahaan tidak dibuat ulang" grep -q "sudah ada" "$WORK/siapkan2.log"
cek "log kedua juga bersih" bersih "$WORK/siapkan2.log"

say "siapkan.sh menolak isian yang salah"
cek "ALTERA_NAMA tidak valid ditolak" bash -c "ALTERA_ENV='ALTERA_NAMA=Nama Salah' bash '$ROOT/deploy/vercel/siapkan.sh' 2>&1 | grep -q 'ALTERA_NAMA harus'"
cek "alamat milik orang lain ditolak" bash -c "ALTERA_ENV=\"\$(printf '%s\n' \"\$ALTERA_ENV\" | sed 's/^ALTERA_NAMA=.*/ALTERA_NAMA=dipakai-orang/')\" bash '$ROOT/deploy/vercel/siapkan.sh' 2>&1 | grep -q 'tidak bisa dipakai'"

say "deploy.sh (build asli di amazonlinux:2023)"
bash "$ROOT/deploy/vercel/deploy.sh" > "$WORK/deploy.log" 2>&1 || { cat "$WORK/deploy.log"; exit 1; }
grep -E 'Build Completed|Terpasang' "$WORK/deploy.log"
FUNC="$ROOT/backend/.vercel/output/functions/api/index.func"
cek "fungsi PHP dibuat" test -f "$FUNC/.vc-config.json"
size_mb="$(python3 - "$FUNC/.vc-config.json" "$ROOT/backend" <<'PY'
import json, os, sys
m = json.load(open(sys.argv[1]))["filePathMap"]
print(int(sum(os.path.getsize(os.path.join(sys.argv[2], p)) for p in m.values() if os.path.exists(os.path.join(sys.argv[2], p))) / 1e6))
PY
)"
echo "  ukuran fungsi: ${size_mb} MB"
cek "ukuran fungsi di bawah batas Vercel 250 MB" test "$size_mb" -lt 250

say "Hasil build dijalankan dengan PHP runtime Vercel (tanpa GD, folder hanya-baca)"
LIBPHP="$(find "$ROOT/backend/.vercel/builders/node_modules/@libphp" -maxdepth 2 -name native -type d | head -n 1)"
env_vercel | python3 -c 'import json, sys; [print(f"{k}={v}") for k, v in json.load(sys.stdin).items()]' > "$WORK/vercel.env"
echo "SESSION_SECURE_COOKIE=false" >> "$WORK/vercel.env"
cat > "$WORK/router.php" <<'PHP'
<?php
// Meniru rute vercel.json: file statis dari public/, sisanya ke api/index.php.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($uri !== '/index.php' && is_file($file = '/var/task/user/public'.$uri)) {
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2'];
    header('Content-Type: '.($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);

    return true;
}
require '/var/task/user/api/index.php';
PHP
docker run -d --name altera-uji-php --network host --read-only --tmpfs /tmp --env-file "$WORK/vercel.env" \
    -e LD_LIBRARY_PATH=/var/task/lib \
    -v "$LIBPHP/php:/var/task/php:ro" -v "$LIBPHP/lib:/var/task/lib:ro" -v "$ROOT/backend:/var/task/user:ro" \
    -v "$WORK/router.php:/var/task/router.php:ro" -w /var/task amazonlinux:2023 \
    php/php -c php/php.ini -S 127.0.0.1:8300 router.php >/dev/null
for _ in $(seq 1 30); do curl -s -o /dev/null http://127.0.0.1:8300/ && break; sleep 1; done
zeta=(--resolve altera-uji-zeta.vercel.app:8300:127.0.0.1)
pusat=(--resolve altera-uji.vercel.app:8300:127.0.0.1)
Z=http://altera-uji-zeta.vercel.app:8300
P=http://altera-uji.vercel.app:8300

cek "runtime tanpa GD" bash -c "! docker exec altera-uji-php sh -c 'LD_LIBRARY_PATH=/var/task/lib /var/task/php/php -c /var/task/php/php.ini -m' | grep -qx gd"
cek "panel pemilik terbuka di alamat pusat" test "$(curl -s -o /dev/null -w '%{http_code}' "${pusat[@]}" "$P/owner/login")" = 200
cek "web admin terbuka di alamat perusahaan" test "$(curl -s -o /dev/null -w '%{http_code}' "${zeta[@]}" "$Z/admin/login")" = 200
cek "CSS panel dilayani" test "$(curl -s -o /dev/null -w '%{http_code}' "${zeta[@]}" "$Z/css/filament/filament/app.css")" = 200
# ALTERA_PEGAWAI_PASSWORD kosong di isian uji: pegawai contoh memakai password admin, bukan "password".
cek "password bawaan pegawai contoh ditolak" test "$(curl -s -o /dev/null -w '%{http_code}' "${zeta[@]}" -H 'Accept: application/json' -d nip=A0225 -d password=password -d device_name=uji "$Z/api/v1/auth/login")" = 422
token="$(curl -s "${zeta[@]}" -H 'Accept: application/json' -d nip=A0225 --data-urlencode 'password=Rahasia$Admin123' -d device_name=uji "$Z/api/v1/auth/login" | val token)"
cek "login aplikasi pegawai" test -n "$token"
cek "akun uji Pak Reza disiapkan" grep -q "Akun uji Pak Reza: siap" "$WORK/siapkan1.log"
reza="$(curl -s "${zeta[@]}" -H 'Accept: application/json' -d nip=REZA01 -d password=RahasiaReza12345 -d device_name=uji "$Z/api/v1/auth/login" | val token)"
cek "login aplikasi akun uji REZA01" test -n "$reza"
python3 -c "import base64,sys; sys.stdout.buffer.write(base64.b64decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='))" > "$WORK/foto.jpg"
cek "unggah foto profil ke S3" test "$(curl -s -o /dev/null -w '%{http_code}' "${zeta[@]}" -H 'Accept: application/json' -H "Authorization: Bearer $token" -F photo=@"$WORK/foto.jpg" "$Z/api/v1/me/photo")" = 200
stored="$(find "$WORK/s3/altera-privat/app/tenant_zeta/employees/photos" -type f | head -n 1)"
cek "foto di S3 terenkripsi" test "$(head -c 4 "$stored")" = ZGE1
cek "foto bisa dibuka kembali" cmp -s "$WORK/foto.jpg" <(curl -s "${zeta[@]}" -H "Authorization: Bearer $token" "$Z/api/v1/me/photo")
cron="$(env_vercel | val CRON_SECRET)"
cek "tugas harian dengan CRON_SECRET" bash -c "curl -s ${pusat[*]} -H 'Authorization: Bearer $cron' $P/_cron/harian | grep -q '\"ok\":true'"
cek "tugas harian tanpa CRON_SECRET ditolak" test "$(curl -s -o /dev/null -w '%{http_code}' "${pusat[@]}" "$P/_cron/harian")" = 404
cek "tidak ada error PHP" bash -c "! docker logs altera-uji-php 2>&1 | grep -qiE 'production\\.ERROR|Fatal error'"

say "Semua uji Vercel lulus"
