#!/usr/bin/env bash
# Buat kunci tanda tangan APK (keystore) untuk build otomatis di GitHub, tanpa memasang Java di komputer.
#   sudo /opt/zguard/deploy/android-key.sh
#
# Kunci disimpan di /root/zguard-android/ (JANGAN hilang: tanpa kunci yang sama, pembaruan aplikasi tidak bisa
# dipasang di atas versi lama). Skrip menampilkan 4 nilai untuk diisi di GitHub → Settings → Secrets and variables
# → Actions. Jangan pernah memasukkan file kunci ke repository (repository ini publik).
set -euo pipefail

KEY_DIR="${ZGUARD_ANDROID_KEY_DIR:-/root/zguard-android}"
ALIAS="${1:-zguard}"
KEYSTORE="$KEY_DIR/zguard-release.jks"
SECRETS="$KEY_DIR/github-secrets.txt"

[[ "$ALIAS" =~ ^[a-z][a-z0-9]{1,29}$ ]] || { echo "Nama kunci hanya huruf kecil/angka, mis. zguard" >&2; exit 1; }
command -v docker >/dev/null 2>&1 || { echo "Docker belum terpasang. Jalankan deploy/install.sh dulu." >&2; exit 1; }

mkdir -p "$KEY_DIR"
chmod 700 "$KEY_DIR"
umask 077

if [ -f "$KEYSTORE" ]; then
    echo "Kunci sudah ada ($KEYSTORE); tidak dibuat ulang. Nilai untuk GitHub:"
else
    password="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 24)"
    echo "Membuat kunci (pertama kali mengunduh Java ±100 MB)..."
    if ! docker run --rm -v "$KEY_DIR:/out" eclipse-temurin:21-jre keytool -genkeypair \
        -keystore /out/zguard-release.jks -storetype PKCS12 -alias "$ALIAS" \
        -keyalg RSA -keysize 2048 -validity 10000 \
        -storepass "$password" -keypass "$password" \
        -dname "CN=Z-Guard, O=Z-Guard, C=ID" >"$KEY_DIR/keytool.log" 2>&1; then
        cat "$KEY_DIR/keytool.log" >&2
        rm -f "$KEYSTORE"
        echo "GAGAL membuat kunci. Periksa koneksi internet server lalu jalankan lagi." >&2
        exit 1
    fi
    rm -f "$KEY_DIR/keytool.log"
    chmod 600 "$KEYSTORE"
    {
        echo "ANDROID_KEYSTORE_BASE64"
        base64 -w0 "$KEYSTORE"
        echo
        echo
        echo "ANDROID_KEYSTORE_PASSWORD"
        echo "$password"
        echo
        echo "ANDROID_KEY_ALIAS"
        echo "$ALIAS"
        echo
        echo "ANDROID_KEY_PASSWORD"
        echo "$password"
    } >"$SECRETS"
    echo "Kunci APK dibuat: $KEYSTORE"
    echo "Nilai untuk GitHub (juga tersimpan di $SECRETS):"
fi

echo
echo "Buka GitHub → repository Z-Guard → Settings → Secrets and variables → Actions → New repository secret."
echo "Buat 4 secret berikut. Nama di baris NAMA, isi = baris di bawahnya (salin utuh, tanpa spasi tambahan)."
echo "-------------------------------------------------------------------------------"
sed -e 's/^ANDROID_/NAMA: ANDROID_/' "$SECRETS"
echo "-------------------------------------------------------------------------------"
echo "Cadangkan juga file $KEYSTORE dan $SECRETS ke laptop/Google Drive."
