# shellcheck shell=bash
# Fungsi bersama untuk skrip Vercel. Dipakai lewat: source deploy/vercel/lib.sh

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
BACKEND="$ROOT/backend"
VERCEL="${VERCEL_BIN:-vercel}"
VERCEL_API="${VERCEL_API:-https://api.vercel.com}"
WORK="${RUNNER_TEMP:-${TMPDIR:-/tmp}}/altera-vercel"
mkdir -p "$WORK"
chmod 700 "$WORK"

fail() {
    echo "::error::$*"
    exit 1
}

# Sembunyikan nilai rahasia dari log GitHub Actions.
mask() {
    if [ -n "${1:-}" ] && [ -n "${GITHUB_ACTIONS:-}" ]; then
        echo "::add-mask::$1"
    fi
}

# Baca isian KEY=nilai dari teks $1 ke array asosiatif ISI. Baris kosong dan baris # dilewati.
declare -gA ISI=()
read_isian() {
    local text="$1" line key val n=0
    while IFS= read -r line || [ -n "$line" ]; do
        n=$((n + 1))
        line="${line%$'\r'}"
        [[ "$line" =~ ^[[:space:]]*(#|$) ]] && continue
        if ! [[ "$line" =~ ^[[:space:]]*([A-Z][A-Z0-9_]*)[[:space:]]*=(.*)$ ]]; then
            # Isi baris tidak dicetak: bisa berisi rahasia.
            fail "Baris ke-$n di ALTERA_ENV tidak berbentuk NAMA=nilai."
        fi
        key="${BASH_REMATCH[1]}"
        val="${BASH_REMATCH[2]}"
        val="${val#"${val%%[![:space:]]*}"}"
        val="${val%"${val##*[![:space:]]}"}"
        if [[ "$val" =~ ^\"(.*)\"$ ]] || [[ "$val" =~ ^\'(.*)\'$ ]]; then
            val="${BASH_REMATCH[1]}"
        fi
        case "$key" in *PASSWORD* | *SECRET* | *_KEY | *EMAIL* | DB_USERNAME | DB_HOST) mask "$val" ;; esac
        ISI[$key]="$val"
    done <<< "$text"
}

need_secrets() {
    [ -n "${VERCEL_TOKEN:-}" ] || fail "Secret VERCEL_TOKEN belum diisi. Lihat docs/Panduan_Vercel.md bagian 4."
    [ -n "${ALTERA_ENV:-}" ] || fail "Secret ALTERA_ENV belum diisi. Lihat docs/Panduan_Vercel.md bagian 4."
    read_isian "$ALTERA_ENV"
    NAMA="${ISI[ALTERA_NAMA]:-}"
    [[ "$NAMA" =~ ^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$ ]] \
        || fail "ALTERA_NAMA harus 3-40 huruf kecil, angka, atau tanda minus (contoh: altera-hris)."
    # shellcheck disable=SC2034 # dipakai skrip pemanggil
    PUSAT="$NAMA.vercel.app"
    # shellcheck disable=SC2034
    ZETA="$NAMA-zeta.vercel.app"
}

# Hubungkan folder backend ke proyek Vercel bernama $NAMA.
vercel_link() {
    (cd "$BACKEND" && "$VERCEL" link --yes --project "$NAMA" --token "$VERCEL_TOKEN" >/dev/null)
}
