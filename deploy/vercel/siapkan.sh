#!/usr/bin/env bash
# Menyiapkan ALTERA di Vercel dari isian ALTERA_ENV: proyek, variabel, dua alamat .vercel.app,
# database Supabase Postgres (pusat + PT. Zeta Karya CIGS + data contoh), dan akun pemilik.
# Dijalankan workflow "Deploy Vercel". Aman diulang: yang sudah ada tidak dibuat ulang.
set -euo pipefail
# shellcheck source=deploy/vercel/lib.sh
source "$(dirname "$0")/lib.sh"

need_secrets
for key in ZGUARD_OPERATOR_NAME ZGUARD_OPERATOR_EMAIL ALTERA_OWNER_PASSWORD ALTERA_ADMIN_EMAIL ALTERA_ADMIN_PASSWORD \
    SUPABASE_PROJECT_REF SUPABASE_DB_HOST SUPABASE_DB_PASSWORD SUPABASE_S3_REGION SUPABASE_S3_KEY SUPABASE_S3_SECRET; do
    [ -n "${ISI[$key]:-}" ] || fail "$key di ALTERA_ENV masih kosong."
done
if [ -n "${ISI[ALTERA_PEGAWAI_PASSWORD]:-}" ] && [ "${#ISI[ALTERA_PEGAWAI_PASSWORD]}" -lt 12 ]; then
    fail "ALTERA_PEGAWAI_PASSWORD minimal 12 karakter."
fi
for key in ALTERA_OWNER_PASSWORD ALTERA_ADMIN_PASSWORD; do
    [ "${#ISI[$key]}" -ge 12 ] || fail "$key minimal 12 karakter."
done
for key in ZGUARD_OPERATOR_EMAIL ALTERA_ADMIN_EMAIL; do
    [[ "${ISI[$key]}" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]] || fail "$key bukan alamat email."
done
[[ "${ISI[SUPABASE_PROJECT_REF]}" =~ ^[a-z0-9]{10,40}$ ]] \
    || fail "SUPABASE_PROJECT_REF hanya huruf kecil dan angka (Project ID di Supabase, bukan alamat lengkap)."
[[ "${ISI[SUPABASE_DB_HOST]}" =~ ^[a-z0-9.-]+\.pooler\.supabase\.com$ ]] \
    || fail "SUPABASE_DB_HOST harus nama host Session pooler saja, mis. aws-0-ap-southeast-1.pooler.supabase.com (tanpa postgresql:// dan tanpa password)."

# *_OVERRIDE hanya untuk uji lokal (server S3 dan PostgreSQL tiruan).
SUPABASE_URL="${SUPABASE_URL_OVERRIDE:-https://${ISI[SUPABASE_PROJECT_REF]}.supabase.co}"

# ---------------------------------------------------------------------------------------------
# 1. Variabel aplikasi: pengaturan tetap + isian + alamat turunan.
# ---------------------------------------------------------------------------------------------
declare -A OUT=()
while IFS= read -r line; do
    [[ "$line" =~ ^[[:space:]]*(#|$) ]] && continue
    OUT[${line%%=*}]="${line#*=}"
done < "$ROOT/deploy/vercel/tetap.env"

for key in ZGUARD_OPERATOR_NAME ZGUARD_OPERATOR_EMAIL SUPABASE_S3_REGION SUPABASE_S3_KEY SUPABASE_S3_SECRET; do
    OUT[$key]="${ISI[$key]}"
done
# Session pooler Supabase: pengguna "postgres.<project-ref>", port 5432, database "postgres".
OUT[DB_HOST]="${SUPABASE_DB_HOST_OVERRIDE:-${ISI[SUPABASE_DB_HOST]}}"
OUT[DB_PORT]="${SUPABASE_DB_PORT_OVERRIDE:-5432}"
OUT[DB_USERNAME]="postgres.${ISI[SUPABASE_PROJECT_REF]}"
OUT[DB_PASSWORD]="${ISI[SUPABASE_DB_PASSWORD]}"
OUT[APP_URL]="https://$PUSAT"
OUT[CENTRAL_DOMAINS]="$PUSAT"
OUT[SUPABASE_S3_ENDPOINT]="${SUPABASE_S3_ENDPOINT_OVERRIDE:-$SUPABASE_URL/storage/v1/s3}"
OUT[SUPABASE_PUBLIC_URL]="$SUPABASE_URL/storage/v1/object/public/${OUT[SUPABASE_PUBLIC_BUCKET]}"

# Notifikasi dari server lewat Firebase (opsional). Secret FCM_SERVICE_ACCOUNT berisi seluruh isi file
# kunci service account (Firebase console: Project settings, Service accounts, Generate new private key).
if [ -n "${FCM_SERVICE_ACCOUNT:-}" ]; then
    fcm_json="$(printf '%s' "$FCM_SERVICE_ACCOUNT" | jq -ce 'select(.type == "service_account"
        and (.project_id | type == "string") and (.client_email | type == "string") and (.private_key | type == "string"))' 2>/dev/null)" \
        || fail "Secret FCM_SERVICE_ACCOUNT bukan kunci service account Firebase yang utuh. Salin ulang seluruh isi file JSON-nya."
    mask "$fcm_json"
    OUT[FCM_CREDENTIALS]="$fcm_json"
    OUT[FCM_PROJECT_ID]="$(printf '%s' "$fcm_json" | jq -r .project_id)"
    echo "Notifikasi Firebase: aktif (proyek ${OUT[FCM_PROJECT_ID]})"
else
    echo "Notifikasi Firebase: belum aktif (secret FCM_SERVICE_ACCOUNT kosong)"
fi

# Akun uji untuk partner (opsional): secret ALTERA_REZA_PASSWORD, terpisah dari ALTERA_ENV.
if [ -n "${ALTERA_REZA_PASSWORD:-}" ]; then
    [ "${#ALTERA_REZA_PASSWORD}" -ge 12 ] || fail "ALTERA_REZA_PASSWORD minimal 12 karakter."
    mask "$ALTERA_REZA_PASSWORD"
fi

# "Lanjutkan dengan Google" (opsional). Klien OAuth tipe Web application dari Google Cloud console
# (Google Auth Platform, Clients). Keduanya harus diisi; tanpa itu tombol Google disembunyikan.
if [ -n "${GOOGLE_OAUTH_CLIENT_ID:-}" ] || [ -n "${GOOGLE_OAUTH_CLIENT_SECRET:-}" ]; then
    [ -n "${GOOGLE_OAUTH_CLIENT_ID:-}" ] && [ -n "${GOOGLE_OAUTH_CLIENT_SECRET:-}" ] \
        || fail "Isi kedua secret GOOGLE_OAUTH_CLIENT_ID dan GOOGLE_OAUTH_CLIENT_SECRET, atau kosongkan keduanya."
    google_id="$(printf '%s' "$GOOGLE_OAUTH_CLIENT_ID" | tr -d '[:space:]')"
    google_secret="$(printf '%s' "$GOOGLE_OAUTH_CLIENT_SECRET" | tr -d '[:space:]')"
    [[ "$google_id" == *.apps.googleusercontent.com ]] \
        || fail "GOOGLE_OAUTH_CLIENT_ID harus berakhiran .apps.googleusercontent.com (salin Client ID, bukan nama klien)."
    mask "$google_secret"
    OUT[GOOGLE_CLIENT_ID]="$google_id"
    OUT[GOOGLE_CLIENT_SECRET]="$google_secret"
    echo "Login Google: aktif"
else
    echo "Login Google: belum aktif (secret GOOGLE_OAUTH_CLIENT_ID kosong)"
fi

# ---------------------------------------------------------------------------------------------
# 2. Proyek Vercel.
# ---------------------------------------------------------------------------------------------
api() {
    # api METHOD PATH [JSON-FILE] -> kode HTTP; isi jawaban di $WORK/api.json
    local args=(-sS -o "$WORK/api.json" -w '%{http_code}' -X "$1" -H "Authorization: Bearer $VERCEL_TOKEN")
    [ -n "${3:-}" ] && args+=(-H 'Content-Type: application/json' --data-binary "@$3")
    curl "${args[@]}" "$VERCEL_API$2"
}

echo "Proyek Vercel: $NAMA"
code="$(api GET "/v9/projects/$NAMA")"
if [ "$code" = 404 ]; then
    printf '{"name":"%s","framework":null}' "$NAMA" > "$WORK/project.json"
    code="$(api POST /v11/projects "$WORK/project.json")"
    [ "$code" = 200 ] || [ "$code" = 201 ] || fail "Gagal membuat proyek Vercel (HTTP $code): $(head -c 300 "$WORK/api.json")"
    echo "  dibuat"
elif [ "$code" = 401 ] || [ "$code" = 403 ]; then
    fail "VERCEL_TOKEN ditolak Vercel (HTTP $code). Buat token baru lalu perbarui secret-nya."
elif [ "$code" != 200 ]; then
    fail "Gagal memeriksa proyek Vercel (HTTP $code): $(head -c 300 "$WORK/api.json")"
fi
vercel_link

# ---------------------------------------------------------------------------------------------
# 3. Kunci: pakai yang sudah tersimpan di Vercel; buat baru hanya bila belum ada.
#    DATA_ENCRYPTION_KEY tidak boleh berganti setelah ada data (data lama tidak bisa dibaca).
# ---------------------------------------------------------------------------------------------
(cd "$BACKEND" && "$VERCEL" env pull "$WORK/lama.env" --environment=production --yes --token "$VERCEL_TOKEN" >/dev/null 2>&1) \
    || : > "$WORK/lama.env"
chmod 600 "$WORK/lama.env"
old() { sed -n "s/^$1=//p" "$WORK/lama.env" | tail -n 1 | sed -e 's/^"//' -e 's/"$//'; }
OUT[APP_KEY]="$(old APP_KEY)"
OUT[DATA_ENCRYPTION_KEY]="$(old DATA_ENCRYPTION_KEY)"
OUT[CRON_SECRET]="$(old CRON_SECRET)"
new_keys=""
[ -n "${OUT[APP_KEY]}" ] || { OUT[APP_KEY]="base64:$(openssl rand -base64 32)"; new_keys="$new_keys APP_KEY"; }
[ -n "${OUT[DATA_ENCRYPTION_KEY]}" ] || { OUT[DATA_ENCRYPTION_KEY]="base64:$(openssl rand -base64 32)"; new_keys="$new_keys DATA_ENCRYPTION_KEY"; }
[ -n "${OUT[CRON_SECRET]}" ] || { OUT[CRON_SECRET]="$(openssl rand -hex 24)"; new_keys="$new_keys CRON_SECRET"; }
for key in APP_KEY DATA_ENCRYPTION_KEY CRON_SECRET; do mask "${OUT[$key]}"; done

# ---------------------------------------------------------------------------------------------
# 4. Kirim semua variabel ke Vercel (sekali panggil, menimpa nilai lama).
# ---------------------------------------------------------------------------------------------
: > "$WORK/final.env"
chmod 600 "$WORK/final.env"
for key in "${!OUT[@]}"; do printf '%s=%s\n' "$key" "${OUT[$key]}" >> "$WORK/final.env"; done
python3 - "$WORK/final.env" "$WORK/env.json" <<'PY'
import json, sys
rows = []
for line in open(sys.argv[1], encoding="utf-8"):
    key, _, value = line.rstrip("\n").partition("=")
    rows.append({"key": key, "value": value, "type": "encrypted", "target": ["production"]})
json.dump(rows, open(sys.argv[2], "w", encoding="utf-8"))
PY
chmod 600 "$WORK/env.json"
code="$(api POST "/v10/projects/$NAMA/env?upsert=true" "$WORK/env.json")"
rm -f "$WORK/env.json"
[ "$code" = 200 ] || [ "$code" = 201 ] || fail "Gagal menyimpan variabel ke Vercel (HTTP $code): $(head -c 300 "$WORK/api.json" | sed 's/"value":"[^"]*"/"value":"***"/g')"
echo "Variabel Vercel tersimpan (${#OUT[@]} variabel)${new_keys:+; kunci baru:$new_keys}"

# ---------------------------------------------------------------------------------------------
# 5. Dua alamat web.
# ---------------------------------------------------------------------------------------------
for domain in "$PUSAT" "$ZETA"; do
    printf '{"name":"%s"}' "$domain" > "$WORK/domain.json"
    code="$(api POST "/v10/projects/$NAMA/domains" "$WORK/domain.json")"
    if [ "$code" = 200 ] || [ "$code" = 201 ]; then
        echo "Alamat ditambahkan: https://$domain"
    elif [ "$(api GET "/v9/projects/$NAMA/domains/$domain")" = 200 ]; then
        echo "Alamat sudah terpasang: https://$domain"
    else
        fail "Alamat $domain tidak bisa dipakai (mungkin sudah milik orang lain). Ganti ALTERA_NAMA lalu jalankan ulang."
    fi
done

# ---------------------------------------------------------------------------------------------
# 6. Database TiDB: tabel pusat, perusahaan PT. Zeta Karya CIGS + data contoh, akun pemilik.
# ---------------------------------------------------------------------------------------------
ENV_FILE="$BACKEND/.env"
[ -e "$ENV_FILE" ] && [ -z "${GITHUB_ACTIONS:-}" ] && fail "backend/.env sudah ada; skrip ini hanya untuk runner GitHub Actions."
trap 'rm -f "$ENV_FILE"' EXIT
: > "$ENV_FILE"
chmod 600 "$ENV_FILE"
for key in "${!OUT[@]}"; do
    val="${OUT[$key]}"
    if [[ "$val" != *"'"* ]]; then
        # Kutip tunggal: isi dibaca apa adanya (termasuk $ dan spasi).
        printf "%s='%s'\n" "$key" "$val" >> "$ENV_FILE"
    else
        val="${val//\\/\\\\}"
        val="${val//\"/\\\"}"
        printf '%s="%s"\n' "$key" "$val" >> "$ENV_FILE"
    fi
done

cd "$BACKEND"
# Tabel pusat di schema sendiri (bukan "public", yang diekspos Data API Supabase).
# shellcheck disable=SC2016 # kode PHP, bukan variabel shell
DB_HOST="${OUT[DB_HOST]}" DB_PORT="${OUT[DB_PORT]}" DB_USERNAME="${OUT[DB_USERNAME]}" DB_PASSWORD="${OUT[DB_PASSWORD]}" \
    DB_DATABASE="${OUT[DB_DATABASE]}" DB_SCHEMA="${OUT[DB_SCHEMA]}" DB_SSLMODE="${OUT[DB_SSLMODE]}" php -r '
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s;sslmode=%s", getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_DATABASE"), getenv("DB_SSLMODE"));
    $pdo = new PDO($dsn, getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE SCHEMA IF NOT EXISTS \"".str_replace("\"", "", getenv("DB_SCHEMA"))."\"");
' || fail "Tidak bisa terhubung ke database Supabase. Periksa SUPABASE_DB_HOST, SUPABASE_DB_PASSWORD, dan SUPABASE_PROJECT_REF."

php artisan migrate --force --no-interaction
tenant_exists="$(php artisan tinker --execute 'echo App\Models\Tenant::query()->whereKey("zeta")->exists() ? "ya" : "tidak";' | tail -n 1)"
if [ "$tenant_exists" = "ya" ]; then
    echo "Perusahaan PT. Zeta Karya CIGS sudah ada: memperbarui tabelnya."
    php artisan tenants:migrate --force --no-interaction >/dev/null
    php artisan zguard:demo-data zeta --lengkapi >/dev/null || echo "Data peragaan tidak dilengkapi (bukan perusahaan peragaan atau ada galat)."
else
    php artisan zguard:tenant-create zeta "PT. Zeta Karya CIGS" --domain="$ZETA" \
        --admin-name="Administrator HR" --admin-email="${ISI[ALTERA_ADMIN_EMAIL]}" \
        --admin-password="${ISI[ALTERA_ADMIN_PASSWORD]}" >/dev/null
    echo "Perusahaan dibuat: PT. Zeta Karya CIGS"
    php artisan zguard:demo-data zeta >/dev/null
    echo "Data contoh terisi (pegawai, absensi, pengajuan, gaji, keuangan, aset)."
fi
# Pegawai contoh tidak memakai password bawaan "password" di internet. Kosong = sama dengan password admin.
pegawai_password="${ISI[ALTERA_PEGAWAI_PASSWORD]:-${ISI[ALTERA_ADMIN_PASSWORD]}}"
hasil="$(php artisan zguard:demo-password zeta --password="$pegawai_password")" \
    || fail "Gagal mengganti password pegawai contoh."
echo "Password pegawai contoh: $(grep -o '[0-9]* akun diganti' <<< "$hasil")."
if [ -n "${ALTERA_REZA_PASSWORD:-}" ]; then
    php artisan zguard:akun-uji zeta --nama=Reza --nip=REZA01 --email=reza@altera.id \
        --password="$ALTERA_REZA_PASSWORD" >/dev/null || fail "Gagal menyiapkan akun uji Pak Reza."
    echo "Akun uji Pak Reza: siap (aplikasi NIP REZA01, web admin sebagai Admin HR)."
else
    echo "Akun uji Pak Reza: dilewati (secret ALTERA_REZA_PASSWORD kosong)."
fi
php artisan zguard:owner-create "${ISI[ZGUARD_OPERATOR_EMAIL]}" --name="${ISI[ZGUARD_OPERATOR_NAME]}" \
    --password="${ISI[ALTERA_OWNER_PASSWORD]}" >/dev/null
echo "Akun pemilik siap."

if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    cat >> "$GITHUB_STEP_SUMMARY" <<EOF
## ALTERA siap

| | Alamat | Login |
| --- | --- | --- |
| Panel pemilik | https://$PUSAT/owner | ZGUARD_OPERATOR_EMAIL dan ALTERA_OWNER_PASSWORD di isian |
| Web admin PT. Zeta Karya CIGS | https://$ZETA/admin | ALTERA_ADMIN_EMAIL dan ALTERA_ADMIN_PASSWORD di isian |
| Aplikasi Android | Build APK dengan api_url \`https://$ZETA/api/v1\` | NIP pegawai contoh (lihat docs/Panduan_Vercel.md) dengan ALTERA_PEGAWAI_PASSWORD, atau ALTERA_ADMIN_PASSWORD bila kosong |

Login web pertama meminta pemasangan 2FA (Google Authenticator). Repo ini publik: ringkasan ini tidak memuat email maupun password.

Simpan **DATA_ENCRYPTION_KEY** dari Vercel (Settings → Environment Variables) di tempat aman, terpisah dari backup.
EOF
fi
