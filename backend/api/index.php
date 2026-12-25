<?php

/*
| Pintu masuk ALTERA di Vercel (runtime vercel-php). Folder proyek hanya-baca, jadi semua yang ditulis Laravel
| (cache, view terkompilasi, file sementara) diarahkan ke /tmp. File privat dan logo disimpan di Supabase Storage
| (ZGUARD_STORAGE=supabase). Server VPS tidak memakai file ini.
*/

$tmp = '/tmp/altera';

foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache', 'storage/framework/sessions',
    'storage/framework/views', 'storage/logs', 'bootstrap'] as $dir) {
    if (! is_dir("$tmp/$dir")) {
        mkdir("$tmp/$dir", 0700, true);
    }
}

$paths = [
    'LARAVEL_STORAGE_PATH' => "$tmp/storage",
    'VIEW_COMPILED_PATH' => "$tmp/storage/framework/views",
    'APP_SERVICES_CACHE' => "$tmp/bootstrap/services.php",
    'APP_PACKAGES_CACHE' => "$tmp/bootstrap/packages.php",
    'APP_CONFIG_CACHE' => "$tmp/bootstrap/config.php",
    'APP_ROUTES_CACHE' => "$tmp/bootstrap/routes.php",
    'APP_EVENTS_CACHE' => "$tmp/bootstrap/events.php",
];

// Bila database MySQL dengan TLS dipakai: bundel CA sistem bila ada; bila tidak, bundel Mozilla di resources/certs.
$ca = getenv('MYSQL_ATTR_SSL_CA') ?: '';
if ($ca === '' || ! is_file($ca)) {
    foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', __DIR__.'/../resources/certs/cacert.pem'] as $candidate) {
        if (is_file($candidate)) {
            $paths['MYSQL_ATTR_SSL_CA'] = $candidate;
            break;
        }
    }
}

foreach ($paths as $name => $value) {
    $_ENV[$name] = $_SERVER[$name] = $value;
    putenv("$name=$value");
}

// Vercel menjalankan file ini sebagai /api/index.php. Tanpa koreksi, Laravel menganggap /api sebagai folder dasar
// sehingga alamat /api/v1/... terbaca v1/... dan API aplikasi pegawai selalu 404.
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = realpath(__DIR__.'/../public/index.php');

// Vercel selalu melayani lewat HTTPS, tetapi tanda itu tidak sampai ke PHP. Tanpa ini Laravel membuat alamat http://
// (font panel diblokir browser sebagai mixed content) dan cookie tidak ditandai aman.
if (getenv('VERCEL') === '1' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = '443';
}

require __DIR__.'/../public/index.php';
