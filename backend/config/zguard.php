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
        'name' => env('ZGUARD_OPERATOR_NAME', 'Pengelola Z-Guard'),
        'email' => env('ZGUARD_OPERATOR_EMAIL'),
    ],

    'security' => [
        // Wajib 2FA (TOTP) untuk semua akun web admin dan panel pemilik.
        'require_mfa' => (bool) env('REQUIRE_MFA', true),
    ],

];
