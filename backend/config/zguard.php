<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enkripsi data sensitif
    |--------------------------------------------------------------------------
    |
    | Kunci induk terpisah dari APP_KEY untuk mengenkripsi kolom sensitif (AES-256-GCM), file privat,
    | blind index (HMAC-SHA256), dan rantai audit log. Kunci per perusahaan diturunkan dengan HKDF,
    | jadi data satu perusahaan tidak bisa dibuka dengan kunci perusahaan lain.
    |
    | DATA_ENCRYPTION_KEY: "base64:" + 32 byte acak. JANGAN hilang: tanpa kunci ini data tidak bisa dibaca.
    | DATA_ENCRYPTION_PREVIOUS_KEYS: kunci lama dipisah koma, dipakai saat rotasi (zguard:crypto-rotate).
    |
    */

    'crypto' => [
        'key' => env('DATA_ENCRYPTION_KEY'),
        'previous_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('DATA_ENCRYPTION_PREVIOUS_KEYS', ''))))),
    ],

    /*
    | Pengelola layanan (penyewa server), ditampilkan di halaman /kebijakan-privasi.
    */
    'operator' => [
        'name' => env('ZGUARD_OPERATOR_NAME', 'Pengelola ALTERA'),
        'email' => env('ZGUARD_OPERATOR_EMAIL'),
    ],

    // Watermark selfie dan QR PNG butuh ekstensi GD (tidak ada di Vercel). Tanpa GD: selfie asli, QR SVG.
    'image_processing' => (bool) env('ZGUARD_IMAGE_PROCESSING', extension_loaded('gd')),

    // Batas ukuran lampiran dan file impor (KB). Vercel menolak request di atas 4,5 MB, jadi di sana 4096.
    'max_upload_kb' => (int) env('ZGUARD_MAX_UPLOAD_KB', 5120),

    // Rahasia untuk GET /_cron/harian (Vercel Cron). Kosong = route dimatikan.
    'cron_secret' => env('CRON_SECRET'),

    'security' => [
        // Wajib 2FA (TOTP) untuk semua akun web admin dan panel pemilik.
        'require_mfa' => (bool) env('REQUIRE_MFA', true),
    ],

];
