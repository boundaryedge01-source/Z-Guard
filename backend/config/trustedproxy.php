<?php

// Proxy tepercaya (dibaca middleware TrustProxies bawaan Laravel). Kosong di VPS biasa: Caddy di container ini
// sendiri yang menerima HTTPS. Mode Cloudflare Tunnel (compose.tunnel.yaml) mengisi rentang IP privat Docker agar
// X-Forwarded-Proto/For dari cloudflared dihormati: URL https, cookie secure, dan rate limit per IP asli.
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
