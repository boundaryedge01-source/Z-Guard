#!/usr/bin/env bash
# CLI vercel tiruan untuk uji: link/pull/env pull/deploy tanpa akun Vercel. "build" memakai CLI asli
# (deploy.sh menjalankannya di container amazonlinux:2023), jadi tidak ditangani di sini.
set -euo pipefail
api="${VERCEL_API:?}"
case "$1" in
    link)
        while [ $# -gt 0 ]; do [ "$1" = --project ] && project="$2"; shift; done
        mkdir -p .vercel
        printf '{"projectId":"%s"}' "${project:?}" > .vercel/project.json
        ;;
    env)
        project="$(sed 's/.*"projectId":"\([^"]*\)".*/\1/' .vercel/project.json)"
        curl -fsS "$api/_env/$project" \
            | python3 -c 'import json, sys; [print(f"{k}=\"{v}\"") for k, v in json.load(sys.stdin).items()]' > "$3"
        ;;
    pull)
        echo 'APP_NAME="ALTERA"' > .vercel/.env.production.local
        echo '{"projectId":"prj_uji","orgId":"team_uji","settings":{"framework":null,"rootDirectory":null,"nodeVersion":"22.x"}}' \
            > .vercel/project.json
        ;;
    deploy)
        # Vercel menolak unggahan lebih dari 15.000 file; backend ini sekitar 18.000 file.
        case " $* " in *" --archive=tgz "*) ;; *) echo "deploy tanpa --archive=tgz" >&2; exit 1 ;; esac
        echo "https://altera-uji-tiruan.vercel.app"
        ;;
    *)
        echo "perintah tiruan tidak dikenal: $1" >&2
        exit 1
        ;;
esac
