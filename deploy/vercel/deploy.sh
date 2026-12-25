#!/usr/bin/env bash
# Membangun backend ALTERA dan mengunggahnya ke Vercel (produksi). Dijalankan workflow "Vercel: deploy"
# dan di akhir "Vercel: siapkan". Butuh secret VERCEL_TOKEN dan ALTERA_ENV (untuk ALTERA_NAMA).
set -euo pipefail
# shellcheck source=deploy/vercel/lib.sh
source "$(dirname "$0")/lib.sh"

need_secrets
cd "$BACKEND"

# Hanya paket produksi (batas ukuran fungsi Vercel 250 MB); AWS SDK dipangkas ke S3 saja (composer.json).
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
# CSS/JS panel Filament ke public/ (tidak disimpan di git), dilayani Vercel sebagai file statis.
env -i PATH="$PATH" HOME="${HOME:-/tmp}" php artisan filament:assets --no-interaction >/dev/null

vercel_link
"$VERCEL" pull --yes --environment=production --token "$VERCEL_TOKEN" >/dev/null
if [ "${VERCEL_BUILD_IN_DOCKER:-1}" = 1 ]; then
    # Runtime vercel-php menjalankan PHP buatan Amazon Linux saat build; di runner Ubuntu PHP itu gagal
    # (glibc berbeda). Build dijalankan di amazonlinux:2023, sama dengan lingkungan build Vercel.
    vercel_cli="$(readlink -f "$(command -v vercel)")"
    node_dir="$(dirname "$(dirname "$(readlink -f "$(command -v node)")")")"
    proxy_env=()
    for name in HTTPS_PROXY HTTP_PROXY NO_PROXY NODE_EXTRA_CA_CERTS; do
        [ -n "${!name:-}" ] && proxy_env+=(-e "$name")
    done
    # shellcheck disable=SC2086 # VERCEL_DOCKER_ARGS sengaja dipecah per spasi
    docker run --rm --network host "${proxy_env[@]}" ${VERCEL_DOCKER_ARGS:-} \
        -e VERCEL_TOKEN -e VERCEL_TELEMETRY_DISABLED=1 -e PATH="$node_dir/bin:/usr/bin:/bin" \
        -v "$node_dir:$node_dir:ro" \
        -v "$BACKEND:/work" -w /work --user "$(id -u):$(id -g)" -e HOME=/tmp \
        amazonlinux:2023 node "$vercel_cli" build --prod --yes --token "$VERCEL_TOKEN"
else
    "$VERCEL" build --prod --yes --token "$VERCEL_TOKEN"
fi
url="$("$VERCEL" deploy --prebuilt --prod --yes --archive=tgz --token "$VERCEL_TOKEN")"
rm -f .vercel/.env.production.local

echo "Terpasang: https://$PUSAT (panel pemilik) dan https://$ZETA (PT. Zeta Karya CIGS)"
if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    {
        echo "## Deploy Vercel selesai"
        echo
        echo "- Panel pemilik: https://$PUSAT/owner"
        echo "- Web admin PT. Zeta Karya CIGS: https://$ZETA/admin"
        echo "- Alamat API untuk Build APK: \`https://$ZETA/api/v1\`"
        echo "- Deployment: $url"
    } >> "$GITHUB_STEP_SUMMARY"
fi
