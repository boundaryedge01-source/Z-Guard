# Z-Guard — Sistem Manajemen Perusahaan

HRIS untuk **PT. Zeta Karya CIGS** (BUJP & outsourcing): web admin + aplikasi Android pegawai.
Rancangan lengkap ada di [`docs/Rancangan_Sistem_ZGuard.md`](docs/Rancangan_Sistem_ZGuard.md).

| Folder | Isi |
| --- | --- |
| `backend/` | Laravel 13 (PHP 8.3) — REST API `/api/v1` untuk aplikasi + web admin Filament 5 di `/admin` |
| `mobile/` | Flutter — aplikasi Android pegawai (absensi) |
| `docs/` | Dokumen rancangan sistem |

## Status: Fase 1 (Absensi)

**Web admin** (`/admin`)
- Dashboard: absensi & keterlambatan hari ini, pegawai per departemen, grafik 30 hari, tabel absensi hari ini.
- Master data: cabang, departemen, jabatan, klien, area (titik GPS + radius + shift), shift (termasuk lintas hari), libur nasional, jenis izin & cuti (opsi *potong gaji* per jenis).
- Data pegawai: filter departemen/jabatan/area/status, akun aplikasi dibuat otomatis (login = NIP), reset password, import/export Excel + template.
- Data absensi: filter tanggal/area/shift/status/departemen, foto selfie masuk & pulang, link Google Maps, koreksi oleh HR (wajib catatan), export Excel.
- Admin & akun dengan role: Superadmin, Admin HR, Admin Payroll, Supervisor (hanya melihat timnya).

**Aplikasi pegawai**
- Login NIP, beranda (sapaan, kartu absen hari ini, rekap bulanan, 7 hari terakhir), absen masuk/pulang (GPS + deteksi fake GPS, pilih shift, selfie kamera depan), riwayat dengan foto, profil (ganti foto & password, keluar).
- Menu fase berikutnya (Izin & Cuti, Lembur, Slip Gaji, Kasbon, Approval) sudah tampil sebagai "Segera".

**Aturan absensi (dicek di server)**
- Jam absen = jam server (Asia/Jakarta), bukan jam HP.
- Ditolak bila: lokasi palsu, di luar radius area, shift bukan untuk area tersebut, di luar jendela shift (dibuka 120 menit sebelum jam masuk), sudah absen di tanggal kerja itu, atau pulang tanpa absen masuk. Penolakan lokasi dicatat di `attendance_rejections`.
- Terlambat bila lewat jam masuk + toleransi shift. Shift lintas hari (mis. 20:00–08:00) tercatat di tanggal mulai shift.
- Selfie dikompres (maks. 720 px, JPEG) dan diberi watermark nama, NIP, waktu, dan koordinat; disimpan di disk privat.

## Menjalankan backend

Kebutuhan: PHP 8.3 (ext: gd, intl, zip, pdo_mysql), Composer, Docker (untuk MySQL).

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
docker compose up -d            # MySQL 8.4 di port 3306 (user/db: zguard)
php artisan migrate --seed      # role, master data, superadmin, + data demo (selain production)
php artisan serve               # http://localhost:8000/admin
```

Akun awal (ubah lewat env `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD` sebelum seeding di production):

| Akun | Login | Password |
| --- | --- | --- |
| Superadmin (web) | `admin@zguard.local` | `password` |
| Supervisor demo (web) | `danru@zguard.local` | `password` |
| Pegawai demo (aplikasi) | NIP `A0225`, `A0226`, `A1516`, `BA214`, `A0100` | `password` |

Test: `php artisan test` (SQLite in-memory; juga sudah dijalankan di MySQL 8.4).

## Menjalankan aplikasi Android

Kebutuhan: Flutter 3.50+ (Dart 3.14), Android SDK, HP/emulator Android 8.0+ (minSdk 26).

```bash
cd mobile
flutter pub get
flutter run                                           # emulator → http://10.0.2.2:8000/api/v1
flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1   # HP fisik di jaringan yang sama
flutter build apk --release --dart-define=API_URL=https://domain-anda/api/v1
```

Build rilis wajib memakai HTTPS (HTTP hanya diizinkan di build debug). Test: `flutter analyze` dan `flutter test`.

## API v1

Semua endpoint memakai header `Accept: application/json`; selain login wajib `Authorization: Bearer <token>`.

| Method | Endpoint | Keterangan |
| --- | --- | --- |
| POST | `/api/v1/auth/login` | `nip`, `password`, `device_name` → `token`, `employee` (maks. 5 percobaan/menit) |
| POST | `/api/v1/auth/logout` | Cabut token |
| GET | `/api/v1/me` | Profil pegawai + area (titik & radius) |
| GET/POST | `/api/v1/me/photo` | Lihat / ganti foto profil (`photo`) |
| PUT | `/api/v1/me/password` | `current_password`, `password`, `password_confirmation` |
| GET | `/api/v1/home?month=&year=` | Sapaan, absensi berjalan, boleh masuk/pulang, rekap bulan, 7 hari terakhir |
| GET | `/api/v1/shifts/today` | Shift untuk area pegawai + `suggested_shift_id` |
| POST | `/api/v1/attendances/check-in` | multipart: `shift_id`, `latitude`, `longitude`, `is_mock_location`, `photo`, `device_info` |
| POST | `/api/v1/attendances/check-out` | multipart: `latitude`, `longitude`, `is_mock_location`, `photo`, `device_info` |
| GET | `/api/v1/attendances?from=&to=` | Riwayat (default 30 hari) |
| GET | `/api/v1/attendances/{id}/photo/{in\|out}` | Foto selfie (hanya pemilik) |

Penolakan absensi dibalas `422` dengan `message` (siap ditampilkan) dan `reason`:
`inactive`, `no_area`, `mock_location`, `outside_radius` (+ `distance_m`, `radius_m`), `shift_not_allowed`,
`outside_shift_window`, `already_checked_in`, `not_checked_in`.
