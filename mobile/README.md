# Z-Guard — Aplikasi Pegawai (Flutter)

Cara menjalankan dan build APK ada di [README utama](../README.md).

- `lib/core/` — konfigurasi (`API_URL`), klien API, model, tema, router
- `lib/features/` — auth, beranda, absensi (GPS, kamera), riwayat, profil
- `lib/core/branding.dart` — nama/logo perusahaan dari server (`GET /branding`) untuk layar login
- `tenants/<kode>/tenant.json` + `tool/build_tenant.dart` — build APK white label per perusahaan
