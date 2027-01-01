# ALTERA — Sistem Manajemen Perusahaan

HRIS untuk perusahaan BUJP & outsourcing: web admin + aplikasi Android pegawai. Dibangun untuk
**PT. Zeta Karya CIGS** dan disewakan ke perusahaan lain sebagai **white label**: satu server, database dan
subdomain terpisah per perusahaan, nama/logo/warna dan APK masing-masing.

- **Cara deploy untuk pemula (Windows, langkah demi langkah): [`docs/Panduan_Deploy_Pemula.md`](docs/Panduan_Deploy_Pemula.md)**
- **Pasang di Vercel untuk presentasi ke client (gratis, tanpa kartu, cukup browser): [`docs/Panduan_Vercel.md`](docs/Panduan_Vercel.md)**
- **Uji coba absensi, patroli QR, dan laporan pos (termasuk pengaturan notifikasi Firebase): [`docs/Panduan_Uji_Patroli.md`](docs/Panduan_Uji_Patroli.md)**
- **Login "Lanjutkan dengan Google" dan 2FA di aplikasi HP (pengaturan Google Cloud, 10 menit): [`docs/Panduan_Login_Google.md`](docs/Panduan_Login_Google.md)**
- Alternatif sementara lewat GitHub Codespaces: [`docs/Demo_Codespaces.md`](docs/Demo_Codespaces.md)
- **Belum punya modal? Pasang gratis di laptop Windows (Rp0, tanpa kartu; domain gratis + Cloudflare Tunnel): [`docs/Panduan_Gratis_Laptop.md`](docs/Panduan_Gratis_Laptop.md)**
- Rancangan sistem: [`docs/Rancangan_Sistem_ZGuard.md`](docs/Rancangan_Sistem_ZGuard.md)
- Deploy ke VPS & menambah perusahaan penyewa: [`docs/Deploy_VPS.md`](docs/Deploy_VPS.md)

| Folder | Isi |
| --- | --- |
| `backend/` | Laravel 13 (PHP 8.3) — REST API `/api/v1` untuk aplikasi + web admin Filament 5 di `/admin` |
| `mobile/` | Flutter — aplikasi Android pegawai (absensi, pengajuan, approval) |
| `docs/` | Dokumen rancangan sistem dan panduan deploy |
| `deploy/` | Skrip server: pasang 1 perintah, update, backup, kunci APK |
| `.github/workflows/` | Build APK otomatis (tombol *Run workflow*) dan uji skrip pemasangan |

## Multi-perusahaan (white label)

| Bagian | Alamat | Isi |
| --- | --- | --- |
| Panel pemilik | `https://<domain-pusat>/owner` | Daftarkan perusahaan penyewa (database dibuat otomatis), masa sewa, kuota pegawai, aktif/nonaktif, branding |
| Web admin perusahaan | `https://<kode>.<domain-pusat>/admin` atau domain sendiri | Semua fitur HRIS, dengan nama/logo/warna perusahaan |
| API aplikasi | `https://<kode>.<domain-pusat>/api/v1` | Setiap APK diarahkan ke subdomain perusahaannya |

- Data tiap perusahaan terpisah total: database MySQL sendiri (`tenant_<kode>`), folder file sendiri, sesi login dan token tidak berlaku di perusahaan lain.
- Perusahaan yang dinonaktifkan atau masa sewanya habis langsung tertolak (web & aplikasi); datanya tetap tersimpan.
- Kuota pegawai per paket dicek saat tambah pegawai dan import Excel.
- HTTPS otomatis untuk setiap subdomain/domain terdaftar (Caddy on-demand TLS).

## Status: Fase 1 (Absensi), Fase 2 (Pengajuan & Approval), Fase 3A–3B (Penggajian), dan Fase 3C–3D (Keuangan & Aset) selesai

**Web admin** (`/admin`)
- Dashboard: absensi & keterlambatan hari ini, pegawai per departemen, grafik 30 hari, tabel absensi hari ini.
- Master data: cabang, departemen, jabatan, klien, area (titik GPS + radius + shift), shift (termasuk lintas hari), libur nasional, jenis izin & cuti (opsi *potong gaji* per jenis).
- Data pegawai: filter departemen/jabatan/area/status, akun aplikasi dibuat otomatis (login = NIP), reset password, import/export Excel + template.
- Data absensi: filter tanggal/area/shift/status/departemen, foto selfie masuk & pulang, link Google Maps, koreksi oleh HR (wajib catatan), export Excel.
- Admin & akun dengan role: Superadmin, Admin HR, Admin Payroll, Keuangan, Supervisor (hanya melihat timnya).

**Aplikasi pegawai**
- Login NIP, beranda (sapaan, kartu absen hari ini, rekap bulanan, 7 hari terakhir), absen masuk/pulang (GPS + deteksi fake GPS, pilih shift, selfie kamera depan), riwayat dengan foto, profil (ganti foto & password, keluar).

**Aturan absensi (dicek di server)**
- Jam absen = jam server (Asia/Jakarta), bukan jam HP.
- Ditolak bila: lokasi palsu, di luar radius area, shift bukan untuk area tersebut, di luar jendela shift (dibuka 120 menit sebelum jam masuk), sudah absen di tanggal kerja itu, atau pulang tanpa absen masuk. Penolakan lokasi dicatat di `attendance_rejections`.
- Terlambat bila lewat jam masuk + toleransi shift. Shift lintas hari (mis. 20:00–08:00) tercatat di tanggal mulai shift.
- Selfie dikompres (maks. 720 px, JPEG) dan diberi watermark nama, NIP, waktu, dan koordinat; disimpan di disk privat.

### Fase 2: Pengajuan & approval berlapis

**Jenis pengajuan:** izin/cuti/sakit, lembur, resign, koreksi absensi. Semua bisa diajukan dari aplikasi, atau oleh
HR atas nama pegawai di web admin; keduanya tetap melewati alur approval.

**Alur approval** (web admin → Pengaturan → Alur Approval)
- Rantai diatur per jenis pengajuan dan per departemen (tanpa departemen = bawaan). Penyetuju per langkah: atasan
  langsung, jabatan (opsional satu departemen), role, atau akun tertentu.
- Bawaan: izin/cuti & koreksi = Atasan → HRD; lembur = Atasan → Manager → HRD; resign = Manager → HRD → Direktur.
- Langkah disalin saat pengajuan dibuat, jadi mengubah alur tidak mengganggu pengajuan yang sedang berjalan.
- Langkah tanpa penyetuju (atau yang penyetujunya si pengaju sendiri) dilewati. Bila semua langkah sisanya kosong,
  pengajuan diteruskan ke **Konfirmasi Admin HR**; pengajuan tidak pernah disetujui otomatis.
- Satu penolakan (wajib alasan) menghentikan pengajuan. Superadmin bisa memutuskan di langkah mana pun (tercatat).

**Aturan (dicek di server)**
- Cuti tahunan 12 hari setelah masa kerja 12 bulan, reset tiap 1 Januari tanpa sisa dibawa; HR bisa menambah/kurangi
  saldo (Kepegawaian → Saldo Cuti). Hari libur nasional tidak dihitung. Tidak boleh tumpang-tindih dengan izin lain;
  lampiran wajib untuk jenis tertentu (mis. sakit); mundur tanggal maks. 7 hari.
- Izin/cuti disetujui → absensi hari-hari itu terisi otomatis dan absen masuk di tanggal itu ditolak.
- Lembur: maks. 4 jam/hari kerja dan 18 jam/minggu (PP 35/2021), lintas tengah malam boleh. Jenis hari (kerja/
  istirahat/libur) dideteksi otomatis; rincian jam × pengali ditampilkan untuk penggajian Fase 4.
- Resign: peringatan bila kurang dari 30 hari; akun pegawai dinonaktifkan pada hari terakhir kerja (tugas harian).
- Koreksi absensi disetujui → absensi diperbarui dan keterlambatan dihitung ulang.
- Ubah/batalkan hanya selama menunggu dan belum ada yang memutuskan. Lampiran jpg/png/pdf maks. 5 MB, disk privat.

**Web admin:** menu Pengajuan (Approval/inbox dengan setujui massal, Izin & Cuti, Lembur, Resign, Koreksi Absensi;
filter, export Excel, cetak formulir dengan kop perusahaan), Saldo Cuti, Alur Approval, kartu dashboard, dan lonceng
notifikasi.

**Aplikasi:** menu Izin & Cuti dan Lembur (daftar per status, saldo cuti, form dengan lampiran kamera/galeri/PDF,
detail dengan riwayat persetujuan), menu Approval untuk atasan (setujui/tolak), lonceng notifikasi, ajukan resign &
koreksi absensi dari Profil, dan ajukan koreksi langsung dari detail riwayat absensi.

**Notifikasi:** tersimpan di aplikasi dan web admin. Push FCM sudah disiapkan di server, aktif setelah kredensial
Firebase diisi dan aplikasi mendaftarkan token (lihat [`docs/Deploy_VPS.md`](docs/Deploy_VPS.md#13-notifikasi-push-fcm-opsional)).

### Fase 3A–3B: Penggajian

**Web admin → Penggajian** (Superadmin & Admin Payroll; izin `payroll.view` / `payroll.manage`)
- **Komponen Gaji**: pendapatan/potongan, tetap per bulan atau per hari hadir, kena pajak, dasar BPJS, dasar lembur.
  Komponen sistem (gaji pokok, lembur, potongan absen, BPJS, PPh 21, kasbon) tidak bisa dihapus.
- **Gaji per Jabatan** (nilai bawaan) dan **Gaji Pegawai** (ubah per pegawai, status PTKP, kepesertaan BPJS, ikut
  penggajian). Import/export Excel per NIP: kolom kosong = tidak diubah, `0` = hapus nilai khusus pegawai.
- **Tarif BPJS & Pajak** (berlaku per tanggal) dan **Tabel TER PPh 21** (PP 58/2023), bisa diubah tanpa ubah kode.
- **Periode Gaji** (bulan kalender): *Hitung gaji* → *Ajukan persetujuan* (bawaan: Admin HR → Direktur, bisa diubah
  di Alur Approval) → *Rilis slip* (pegawai mendapat notifikasi) → *Kunci periode*. Laporan Excel: rekap, file transfer
  bank, BPJS, PPh 21, plus PDF semua slip. Slip bisa diberi penyesuaian manual (wajib alasan) selama belum diajukan;
  penyesuaian tetap ada saat dihitung ulang.
- **Pengajuan → Kasbon**: disetujui (Atasan → HRD) → cicilan rata mulai bulan berikutnya, otomatis dipotong dari gaji.

**Aturan perhitungan**
- Komponen tetap diprorata bila masuk/keluar di tengah bulan; komponen harian × hari hadir.
- Potongan tidak hadir = gaji pokok ÷ hari kerja × hari `alpa` + izin yang jenisnya *potong gaji*.
- Lembur = (komponen dasar lembur ÷ 173) × jam setara dari lembur yang disetujui.
- BPJS Kesehatan 4% + 1% (batas upah Rp12 jt), JHT 3,7% + 2%, JP 2% + 1% (batas Rp10.547.400), JKK 0,24%, JKM 0,3%.
- PPh 21: TER bulanan Januari–November; Desember atau bulan terakhir bekerja memakai Pasal 17 setahun dikurangi
  PPh 21 yang sudah dipotong. Status PTKP kosong dihitung TK/0 dan diberi peringatan di slip.
- Cicilan kasbon ditunda bila gaji bersih tidak cukup. Setelah periode disetujui, izin/lembur/koreksi untuk tanggal
  di periode itu ditolak.

**Aplikasi**: menu **Slip Gaji** (slip yang sudah dirilis, rincian, unduh PDF) dan **Kasbon** (sisa kasbon, jadwal
cicilan, ajukan/ubah/batalkan). Persetujuan periode gaji hanya lewat web admin.

> Tarif dan tabel TER bawaan disalin dari aturan yang berlaku (PP 58/2023, PMK 168/2023, ketentuan BPJS). Mohon
> dicek sekali oleh akuntan/konsultan pajak perusahaan sebelum gaji pertama dibayar.

### Fase 3C: Keuangan (buku besar)

**Web admin → Keuangan** (Superadmin & role **Keuangan**; izin `finance.view` / `finance.manage`). Role Keuangan
tidak melihat rincian slip gaji maupun alasan izin/sakit pegawai.
- **Bagan Akun** bawaan untuk perusahaan jasa outsourcing (kas, bank, piutang, aset tetap, utang gaji/BPJS/PPh 21,
  pendapatan jasa, beban gaji, penyusutan, dll.). Akun sistem tidak bisa dihapus.
- **Jurnal**: nomor tanpa celah per tahun (`JU-2027-000001`), debit harus sama dengan kredit, jurnal yang sudah
  diposting tidak bisa diubah — koreksi lewat *Batalkan* (jurnal balik otomatis). **Jurnal manual** (mis. tagihan ke
  klien) disetujui Keuangan → Direktur; pembuat jurnal tidak bisa menyetujui jurnalnya sendiri.
- **Jurnal otomatis**: rilis gaji (beban gaji & BPJS per pusat biaya/klien; utang gaji, BPJS, PPh 21; piutang kasbon),
  **Pembayaran Gaji** (tandai gaji dibayar, setor BPJS, setor PPh 21, cairkan kasbon), realisasi pengeluaran,
  penyusutan, dan pelepasan aset. Setiap sumber hanya bisa dijurnal sekali.
- **Periode Buku** (bulan kalender): tutup/buka periode (buka ulang hanya Superadmin). Penutupan ditolak bila masih ada
  jurnal menunggu, gaji yang sudah dirilis tapi belum dijurnal, atau penyusutan bulan itu belum dijalankan. *Tutup
  tahun* memindahkan laba/rugi ke laba ditahan.
- **Saldo Awal** per tahun (harus seimbang) diposting sebagai jurnal 1 Januari.
- **Pusat Biaya** disinkron dari klien dan departemen.
- **Laporan Keuangan**: Neraca Saldo, Laba Rugi (filter pusat biaya), Neraca, Buku Besar; export Excel.

### Fase 3D: Aset dan pengeluaran CAPEX/OPEX

**Web admin → Aset** (Superadmin, Keuangan, Admin HR; izin `assets.view` / `assets.manage`)
- **Pengajuan Pengeluaran** (juga dari aplikasi): daftar barang/jasa, kategori, vendor, lampiran. Alur bawaan
  (bisa diubah di Alur Approval, per langkah bisa diberi syarat jenis & nominal):
  OPEX ≤ Rp5 jt: Atasan → Keuangan; OPEX > Rp5 jt dan semua CAPEX: Atasan → Keuangan → Direktur.
  Sisa **Anggaran** divisi ditampilkan sebagai peringatan (tidak memblokir). Setelah disetujui, Keuangan *Catat
  realisasi* (nominal aktual, dibayar tunai/bank atau utang usaha) → jurnal otomatis; CAPEX membuat aset
  *menunggu diterima*.
- **Daftar Aset**: kode `AST-2027-0001`, label QR (PDF), terima barang, serahkan ke pegawai (pegawai konfirmasi dari
  aplikasi), kembalikan/rusak, lepas (jual/hapus/hilang) dengan jurnal laba/rugi. Aset lama bisa didaftarkan dengan
  atau tanpa jurnal perolehan.
- **Kategori Aset** mengikuti kelompok PMK 72/2023 (Kelompok 1 = 4 tahun, Kelompok 2 = 8 tahun, bangunan 20 tahun,
  tanah tidak disusutkan); metode garis lurus atau saldo menurun.
- **Penyusutan** otomatis tiap tanggal 1 untuk bulan sebelumnya (`zguard:depreciate`), atau dijalankan manual.

**Aplikasi**: Profil → **Pengajuan pengeluaran** (formulir barang/jasa + sisa anggaran) dan **Aset saya**
(*Konfirmasi terima*). Approver melihat rincian barang dan peringatan anggaran di kotak masuk approval.

> Bagan akun dan kategori aset bawaan adalah titik awal yang umum; mohon dicek akuntan perusahaan sebelum saldo awal
> diisi. Penagihan (invoice) ke klien belum ada di sistem — sementara dicatat lewat jurnal manual.

## Keamanan data

- Data pribadi pegawai (NIK, NPWP, BPJS, HP, alamat, tanggal lahir, kontak darurat, rekening), koordinat GPS, info
  perangkat, dan alasan pengajuan dienkripsi **AES-256-GCM** dengan kunci `DATA_ENCRYPTION_KEY` yang terpisah dari
  `APP_KEY` dan diturunkan per perusahaan. Pencarian NIK/HP memakai blind index HMAC-SHA256.
- Selfie, foto pegawai, dan lampiran dienkripsi isinya; web admin menampilkannya lewat tautan bertanda tangan 10 menit.
- Password **Argon2id**; **2FA (aplikasi authenticator) wajib** untuk web admin dan panel pemilik.
- Rate limit login aplikasi (per NIP+IP, per NIP per jam, per IP) dan API.
- **Log audit anti-ubah** per perusahaan (rantai HMAC-SHA256, tanpa data pribadi mentah), diverifikasi harian.

Detail: [`docs/Keamanan_Data.md`](docs/Keamanan_Data.md).

## Menjalankan backend

Kebutuhan: PHP 8.3 (ext: gd, intl, zip, pdo_mysql), Composer, Docker (untuk MySQL).

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
docker compose up -d            # MySQL 8.4 di port 3306 (user/db: zguard)
php artisan migrate --seed      # pemilik demo + perusahaan "demo" (database tenant_demo) berisi data contoh
php artisan serve               # panel pemilik: http://localhost:8000/owner
                                # web admin perusahaan demo: http://demo.localhost:8000/admin
```

Di produksi, seeder tidak membuat data demo; gunakan `php artisan zguard:owner-create` dan
`php artisan zguard:tenant-create` (lihat [`docs/Deploy_VPS.md`](docs/Deploy_VPS.md)).

Akun demo lokal:

| Akun | Login | Password |
| --- | --- | --- |
| Pemilik SaaS (`localhost:8000/owner`) | `owner@zguard.local` | `password` |
| Superadmin perusahaan demo (`demo.localhost:8000/admin`) | `admin@zguard.local` | `password` |
| Supervisor demo (web) | `danru@zguard.local` | `password` |
| Pegawai demo (aplikasi) | NIP `A0225`, `A0226`, `A1516`, `BA214`, `A0100` | `password` |

Data demo berisi contoh pengajuan: `A0100` (Danru, atasan) punya menu Approval; `A0225` dan `A0226` punya pengajuan
menunggu, disetujui, dan ditolak.

Test: `php artisan test`. Setiap test berjalan di perusahaan uji `test.localhost` dengan database SQLite sendiri
(termasuk test isolasi data antarperusahaan dan panel pemilik). Alur multi-tenant juga sudah dicoba manual di MySQL 8.4.

## Menjalankan aplikasi Android

Kebutuhan: Flutter 3.50+ (Dart 3.14), Android SDK, HP/emulator Android 8.0+ (minSdk 26).

```bash
cd mobile
flutter pub get
flutter run                                  # emulator → http://10.0.2.2:8000/api/v1 (perusahaan demo)
dart run tool/build_tenant.dart demo         # APK rilis untuk satu perusahaan → build/tenants/demo/
```

Satu APK per perusahaan: nama aplikasi, `applicationId`, ikon, warna, alamat server, dan kunci tanda tangan diatur
di `mobile/tenants/<kode>/` (lihat [`docs/Deploy_VPS.md`](docs/Deploy_VPS.md#8-apk-per-perusahaan)). HP fisik di
jaringan yang sama: tambahkan IP komputer (mis. `192.168.1.10`) sebagai domain perusahaan demo di panel pemilik, lalu
`flutter run --dart-define=API_URL=http://192.168.1.10:8000/api/v1`.

Build rilis wajib memakai HTTPS (HTTP hanya diizinkan di build debug). Test: `flutter analyze` dan `flutter test`.

## API v1

Semua endpoint ada di domain perusahaan (`<kode>.<domain-pusat>`) dan memakai header `Accept: application/json`; selain branding & login wajib `Authorization: Bearer <token>`.

| Method | Endpoint | Keterangan |
| --- | --- | --- |
| GET | `/api/v1/branding` | Nama perusahaan, nama aplikasi, warna, logo (tanpa login) |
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
| GET | `/api/v1/leave-types` | Jenis izin & cuti (wajib lampiran, potong gaji, pakai saldo) |
| GET | `/api/v1/leave-balance?year=` | Saldo cuti tahunan: hak, terpakai, penyesuaian, sisa |
| GET/POST | `/api/v1/{jenis}` | Daftar pengajuan sendiri (`?status=`) / ajukan baru (multipart bila ada `attachment`) |
| GET/PUT | `/api/v1/{jenis}/{id}` | Detail / ubah selama menunggu (dengan file: `POST` + `_method=PUT`) |
| POST | `/api/v1/{jenis}/{id}/cancel` | Batalkan selama menunggu |
| GET | `/api/v1/approvals` | Pengajuan yang menunggu keputusan saya |
| GET | `/api/v1/approvals/history` | Pengajuan yang sudah saya putuskan |
| GET | `/api/v1/approvals/{tipe}/{id}` | Detail + riwayat langkah (pemilik, penyetuju, HR) |
| POST | `/api/v1/approvals/{tipe}/{id}/approve\|reject` | `note` (wajib untuk tolak) |
| GET | `/api/v1/requests/{tipe}/{id}/attachment` | Unduh lampiran (pemilik, penyetuju, HR) |
| GET | `/api/v1/notifications` | Notifikasi (berhalaman) + jumlah belum dibaca |
| POST | `/api/v1/notifications/read` | Tandai dibaca (`ids[]`, kosong = semua) |
| PUT | `/api/v1/me/device-token` | `token` FCM (kosong = hapus) |
| GET | `/api/v1/payslips` | Slip gaji sendiri dari periode yang sudah dirilis (berhalaman) |
| GET | `/api/v1/payslips/{id}` | Detail slip + rincian (`items`), menandai sudah dibaca |
| GET | `/api/v1/payslips/{id}/pdf` | Slip gaji PDF (maks. 30/menit) |
| GET | `/api/v1/loans/summary` | Sisa kasbon, cicilan berikutnya, batas nominal & lama cicilan |
| GET | `/api/v1/expenditure-categories` | Kategori pengeluaran aktif + sisa anggaran divisi per jenis (`budgets.opex`, `budgets.capex`) |
| GET | `/api/v1/assets/mine` | Aset yang sedang saya pegang (tanpa nilai rupiah) |
| POST | `/api/v1/assets/assignments/{id}/confirm` | Konfirmasi serah terima aset (`device` opsional) |

Penolakan absensi dibalas `422` dengan `message` (siap ditampilkan) dan `reason`:
`inactive`, `no_area`, `mock_location`, `outside_radius` (+ `distance_m`, `radius_m`), `shift_not_allowed`,
`outside_shift_window`, `already_checked_in`, `not_checked_in`, `on_leave`.

`{jenis}` = `leave-requests`, `overtime-requests`, `resignations`, `attendance-corrections`, `loan-requests`
(kasbon: `amount`, `tenor_months`, `reason`), `expenditure-requests` (pengeluaran: `expenditure_category_id`,
`vendor`, `items[n][name|qty|price]`, `reason`; respons `warning` berisi peringatan anggaran); `{tipe}` = `leave`,
`overtime`, `resignation`, `attendance_correction`, `loan`, `expenditure`. `GET /home` juga mengirim
`pending_approvals`, `is_approver`, dan `unread_notifications`.
