# Panduan Deploy Z-Guard ke VPS (White Label, Multi-Perusahaan)

Z-Guard dijalankan sebagai **satu server untuk semua perusahaan penyewa**. Setiap perusahaan punya:

- **database MySQL sendiri** (`tenant_<kode>`) dan folder file sendiri (selfie, foto pegawai);
- **subdomain sendiri**, misalnya `acme.zguard.id`, atau domain milik perusahaan itu (`hr.acme.co.id`);
- **nama, warna, dan logo sendiri** di web admin, plus **APK sendiri** (lihat bagian 8).

Pemilik layanan (Anda) mengelola semua perusahaan dari **panel pemilik** di domain pusat: `https://zguard.id/owner`.

> **Baru pertama kali?** Baca [`Panduan_Deploy_Pemula.md`](Panduan_Deploy_Pemula.md). Pemasangan cukup satu perintah
> (`deploy/install.sh`) yang menjalankan langkah 3–7 di bawah secara otomatis, dan APK dibuat oleh GitHub Actions.
> Dokumen ini adalah rujukan teknis untuk pemasangan manual.

> **Kenapa tidak Vercel?** Vercel ditujukan untuk aplikasi frontend/serverless. Z-Guard butuh PHP yang berjalan
> terus, database MySQL, penyimpanan file permanen untuk selfie, antrian (queue), dan penjadwal. Karena itu deploy
> ke Vercel gagal. VPS dengan Docker memenuhi semuanya dengan biaya tetap.

---

## 1. Kebutuhan

| Item | Rekomendasi awal |
| --- | --- |
| VPS | Ubuntu 24.04, 2 vCPU, 4 GB RAM, 60 GB SSD (cukup untuk ±10 perusahaan kecil–menengah). Penyedia lokal (Biznet Gio, IDCloudHost, dll.) atau DigitalOcean/Vultr region Singapura. |
| Domain | Satu domain pusat, misalnya `zguard.id`. |
| Akses | SSH ke VPS sebagai user dengan sudo. |
| Port terbuka | 22 (SSH), 80 dan 443 (web). |

Ganti `zguard.id` di panduan ini dengan domain Anda.

## 2. Atur DNS

Di pengelola DNS domain, buat dua record yang mengarah ke IP VPS:

| Tipe | Nama | Nilai |
| --- | --- | --- |
| A | `@` (zguard.id) | `IP_VPS` |
| A | `*` (semua subdomain) | `IP_VPS` |

Record `*` membuat setiap perusahaan baru langsung bisa diakses di `<kode>.zguard.id` tanpa mengubah DNS lagi.
Tunggu sampai DNS aktif (cek: `ping acme.zguard.id` menjawab dari IP VPS).

## 3. Siapkan VPS

```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER      # keluar lalu login SSH lagi
sudo ufw allow OpenSSH && sudo ufw allow 80 && sudo ufw allow 443 && sudo ufw enable
```

## 4. Ambil kode dan isi konfigurasi

```bash
git clone https://github.com/boundaryedge01-source/Z-Guard.git
cd Z-Guard/backend
cp .env.production.example .env
nano .env
```

Isi minimal di `.env`:

| Variabel | Contoh | Keterangan |
| --- | --- | --- |
| `APP_URL` | `https://zguard.id` | Domain pusat |
| `CENTRAL_DOMAINS` | `zguard.id` | Domain pusat (pisahkan koma bila lebih dari satu) |
| `ACME_EMAIL` | `admin@zguard.id` | Email untuk sertifikat HTTPS Let's Encrypt |
| `DB_PASSWORD` | acak, panjang | Password database aplikasi |
| `DB_ROOT_PASSWORD` | acak, panjang | Password root MySQL |

Buat `APP_KEY` (sekali saja, simpan baik-baik):

```bash
docker run --rm -v "$PWD":/app -w /app php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

Salin hasilnya ke `APP_KEY=` di `.env`.

Buat juga `DATA_ENCRYPTION_KEY` (kunci enkripsi data pribadi, **berbeda** dari `APP_KEY`) dengan perintah yang sama
dan isi ke `DATA_ENCRYPTION_KEY=`. Simpan salinannya di password manager, terpisah dari backup: tanpa kunci ini data
pribadi pegawai dan foto tidak bisa dibuka, termasuk dari backup. Lihat [`Keamanan_Data.md`](Keamanan_Data.md).
`REQUIRE_MFA=true` (bawaan) mewajibkan 2FA untuk semua akun web admin dan panel pemilik.

> Bila `DB_USERNAME` atau `TENANT_DB_PREFIX` diubah dari bawaan (`zguard` / `tenant_`), sesuaikan juga
> `docker/mysql/init.sql` sebelum menjalankan pertama kali. File itu memberi izin membuat database per perusahaan.

## 5. Jalankan

```bash
docker compose -f compose.production.yaml up -d --build
docker compose -f compose.production.yaml logs -f app     # Ctrl+C untuk keluar
```

Saat container `app` hidup, migrasi database pusat dan semua database perusahaan dijalankan otomatis.
Layanan yang berjalan:

| Container | Fungsi |
| --- | --- |
| `app` | Web (FrankenPHP + Caddy): panel pemilik, web admin perusahaan, API aplikasi, HTTPS otomatis |
| `queue` | Pekerjaan latar belakang |
| `scheduler` | Tugas terjadwal |
| `mysql` | Database pusat + database tiap perusahaan |

**HTTPS:** sertifikat Let's Encrypt diterbitkan otomatis saat sebuah domain pertama kali dibuka, dan hanya untuk
domain yang terdaftar (domain pusat, subdomain perusahaan, atau domain sendiri perusahaan). Akses pertama ke
subdomain baru bisa butuh beberapa detik.

## 6. Buat akun pemilik

```bash
docker compose -f compose.production.yaml exec app php artisan zguard:owner-create admin@zguard.id --name="Nama Anda"
```

Password acak ditampilkan sekali; simpan. Login di `https://zguard.id/owner`.

## 7. Daftarkan perusahaan penyewa

**Lewat panel pemilik** (`/owner` → Perusahaan Penyewa → Daftarkan perusahaan), isi:

- **Kode tenant**: huruf kecil/angka, misalnya `acme`. Tidak bisa diubah. Dipakai untuk nama database.
- **Nama perusahaan**, **subdomain** (misalnya `acme` → `acme.zguard.id`), **sewa berakhir**, **kuota pegawai**.
- **Branding**: nama aplikasi, warna utama, logo.
- **Superadmin pertama**: email & password yang diserahkan ke HR perusahaan.

Sistem otomatis membuat database perusahaan, mengisi role & master data awal, lalu akun superadminnya.
Perusahaan login di `https://acme.zguard.id/admin`.

**Lewat terminal** (alternatif):

```bash
docker compose -f compose.production.yaml exec app php artisan zguard:tenant-create acme "PT Acme Security" --admin-email=hr@acme.co.id
```

**Domain sendiri perusahaan** (opsional): minta perusahaan membuat record `CNAME hr.acme.co.id → acme.zguard.id`
(atau A ke IP VPS), lalu tambahkan `hr.acme.co.id` di form *Ubah* perusahaan, bagian Domain.

**Menonaktifkan**: tombol *Nonaktifkan* di daftar perusahaan, atau isi *Sewa berakhir*. Web admin dan aplikasi
perusahaan itu langsung tertolak dengan pesan "Layanan sedang tidak aktif". Data tetap tersimpan. Penghapusan
perusahaan beserta datanya sengaja tidak disediakan di panel agar tidak terjadi kehilangan data tanpa sengaja.

## 8. APK per perusahaan

Setiap perusahaan mendapat APK dengan nama, ikon, warna, dan alamat server sendiri. Di komputer yang memiliki
Flutter + Android SDK:

1. Salin `mobile/tenants/demo/` menjadi `mobile/tenants/acme/`, lalu ubah `tenant.json`:

   ```json
   {
     "company_name": "PT Acme Security",
     "app_name": "Acme Guard",
     "application_id": "id.co.acme.guard",
     "api_url": "https://acme.zguard.id/api/v1",
     "primary_color": "#B91C1C"
   }
   ```

   `application_id` harus unik per perusahaan dan tidak boleh diubah setelah APK dipasang/diunggah ke Play Store.

2. (Opsional) Ikon: letakkan `res/mipmap-*/ic_launcher.png` milik perusahaan di `mobile/tenants/acme/res/`
   (struktur sama dengan `android/app/src/main/res`).

3. (Wajib untuk rilis/Play Store) Kunci tanda tangan per perusahaan. Simpan di luar Git:

   ```bash
   keytool -genkey -v -keystore mobile/tenants/acme/release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias acme
   ```

   lalu buat `mobile/tenants/acme/key.properties`:

   ```properties
   storeFile=/path/lengkap/ke/mobile/tenants/acme/release.jks
   storePassword=...
   keyAlias=acme
   keyPassword=...
   ```

   Simpan cadangan file `.jks` dan passwordnya. Tanpa itu, pembaruan aplikasi tidak bisa dipasang di atas versi lama.

4. Build:

   ```bash
   cd mobile
   dart run tool/build_tenant.dart acme --dry-run     # cek konfigurasi
   dart run tool/build_tenant.dart acme               # APK  → build/tenants/acme/acme-guard.apk
   dart run tool/build_tenant.dart acme --appbundle   # AAB untuk Play Store
   ```

Logo dan nama yang diisi di panel pemilik juga tampil di layar login aplikasi (diambil dari `/api/v1/branding`),
jadi perubahan logo tidak perlu build ulang APK.

## 9. Pembaruan aplikasi

```bash
cd Z-Guard && git pull
cd backend && docker compose -f compose.production.yaml up -d --build
```

Migrasi baru otomatis dijalankan untuk database pusat dan semua perusahaan.

## 10. Cadangan (backup)

Bila memasang dengan `deploy/install.sh`, backup harian sudah otomatis lewat `deploy/backup.sh` (termasuk salinan ke
Google Drive bila `ZGUARD_BACKUP_REMOTE` diisi); cara memulihkannya ada di `Panduan_Deploy_Pemula.md` langkah 8b.
Untuk pemasangan manual, jalankan harian (misalnya lewat `crontab -e`), lalu salin hasilnya ke luar VPS:

```bash
cd ~/Z-Guard/backend
mkdir -p ~/backup
# Database pusat dan semua perusahaan (tanpa skema sistem mysql, agar user database server baru tidak tertimpa)
docker compose -f compose.production.yaml exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --databases $(mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SHOW DATABASES" | grep -Ev "^(mysql|sys|information_schema|performance_schema)$")' | gzip > ~/backup/db-$(date +%F).sql.gz
# File (selfie, foto pegawai, logo)
docker run --rm -v zguard_storage:/data -v ~/backup:/backup alpine tar czf /backup/storage-$(date +%F).tgz -C /data .
```

Nama volume `zguard_storage` berasal dari `name: zguard` di `compose.production.yaml`; cek dengan `docker volume ls`.

Isi database (kolom data pribadi) dan file (selfie, foto, lampiran) di backup terenkripsi. Backup sengaja tidak
menyertakan `.env`; untuk memulihkan, Anda butuh `APP_KEY` dan **`DATA_ENCRYPTION_KEY`** yang sama dari password manager.

## 11. Perintah berguna

| Kebutuhan | Perintah (dari folder `backend/`) |
| --- | --- |
| Lihat log web | `docker compose -f compose.production.yaml logs -f app` |
| Daftar perusahaan | `docker compose -f compose.production.yaml exec app php artisan tenants:list` |
| Jalankan perintah di satu perusahaan | `docker compose -f compose.production.yaml exec app php artisan tenants:run <perintah> --tenants=acme` |
| Restart semua | `docker compose -f compose.production.yaml restart` |
| Atur ulang password admin perusahaan | `docker compose -f compose.production.yaml exec app php artisan zguard:reset-password acme hr@acme.co.id` |
| Matikan 2FA akun yang kehilangan HP | `docker compose -f compose.production.yaml exec app php artisan zguard:mfa-reset acme hr@acme.co.id` (panel pemilik: `zguard:mfa-reset owner email`) |
| Periksa keutuhan log audit | `docker compose -f compose.production.yaml exec app php artisan zguard:audit-verify` |
| Rotasi kunci enkripsi data | lihat [`Keamanan_Data.md`](Keamanan_Data.md#rotasi-kunci) (`zguard:data-key`, lalu `zguard:crypto-rotate`) |

## 12. Pengembangan lokal

Di komputer developer (tanpa Docker untuk PHP):

```bash
cd backend
docker compose up -d                 # MySQL
php artisan migrate:fresh --seed     # pemilik demo + perusahaan "demo"
php artisan serve
```

| Alamat | Isi | Login |
| --- | --- | --- |
| `http://localhost:8000/owner` | Panel pemilik | `owner@zguard.local` / `password` |
| `http://demo.localhost:8000/admin` | Web admin perusahaan demo | `admin@zguard.local` / `password` |
| `http://demo.localhost:8000/api/v1` | API perusahaan demo | NIP `A0225` / `password` |

Emulator Android memakai `http://10.0.2.2:8000/api/v1`, yang sudah terdaftar sebagai domain perusahaan demo.

## 13. Notifikasi push (FCM, opsional)

Notifikasi pengajuan (ada pengajuan baru untuk disetujui, pengajuan disetujui/ditolak) **selalu** tersimpan dan tampil
di lonceng web admin serta menu Notifikasi aplikasi. Push ke HP lewat Firebase Cloud Messaging bisa dinyalakan
kapan saja tanpa mengubah data.

**Status sekarang:** sisi server sudah siap (kirim lewat FCM HTTP v1, token kedaluwarsa dihapus otomatis, endpoint
`PUT /api/v1/me/device-token`). Aplikasi Flutter **belum** mendaftarkan token: perlu paket `firebase_messaging` dan
file `google-services.json`, dikerjakan pada tahap berikutnya. Sampai itu selesai, mengisi kredensial di bawah tidak
mengirim push apa pun (tidak ada token tersimpan), dan tidak menimbulkan error.

1. Buat **satu** proyek di [Firebase Console](https://console.firebase.google.com/) untuk semua perusahaan.
2. Tambahkan aplikasi Android untuk **setiap** `application_id` perusahaan (`mobile/tenants/<kode>/tenant.json`),
   misalnya `id.co.zguard.zguard` dan `id.co.acme.guard`. Unduh `google-services.json` (berisi semua aplikasi);
   file ini dipakai saat build APK.
3. Project settings → Service accounts → **Generate new private key**. Simpan file JSON-nya, jangan dimasukkan ke Git.
4. Salin ke VPS, lalu ke volume penyimpanan (dibaca bersama oleh `app`, `queue`, dan `scheduler`):

   ```bash
   cd ~/Z-Guard/backend
   docker compose -f compose.production.yaml cp ~/firebase-service-account.json app:/app/storage/app/firebase.json
   ```

5. Isi `.env`, lalu jalankan ulang:

   | Variabel | Contoh | Keterangan |
   | --- | --- | --- |
   | `FCM_PROJECT_ID` | `zguard-12345` | Project ID di Firebase Console |
   | `FCM_CREDENTIALS` | `/app/storage/app/firebase.json` | Path file service account (atau isi JSON-nya langsung) |

   ```bash
   docker compose -f compose.production.yaml up -d
   ```

Kosongkan kedua variabel untuk mematikan push lagi. Bila kredensial salah, push dilewati dan dicatat di log
(`docker compose -f compose.production.yaml logs app`); notifikasi di aplikasi dan web admin tetap berjalan.
