# Panduan Pasang ALTERA di Vercel (gratis, tanpa kartu, cukup browser)

Panduan ini memasang ALTERA di internet tanpa VPS dan tanpa terminal. Semua dikerjakan dari browser di laptop
Windows. Cukup dua akun gratis (Supabase dan Vercel). Waktunya sekitar 45 menit.

| Bagian | Layanan | Biaya |
| --- | --- | --- |
| Web (panel pemilik, web admin, API aplikasi) | **Vercel**, paket Hobby | Rp0 |
| Database dan file (selfie, foto pegawai, lampiran, logo) | **Supabase**, paket Free | Rp0 |
| APK Android | **GitHub Actions** (workflow "Build APK") | Rp0 |

Hasil akhirnya (contoh dengan nama `altera-hris`):

| Yang didapat | Alamat |
| --- | --- |
| Panel pemilik | `https://altera-hris.vercel.app/owner` |
| Web admin PT. Zeta Karya CIGS | `https://altera-hris-zeta.vercel.app/admin` |
| Alamat server untuk APK | `https://altera-hris-zeta.vercel.app/api/v1` |

> **Yang perlu diketahui sebelum mulai**
>
> - Paket gratis Vercel hanya untuk pemakaian **non-komersial**. Cocok untuk memperlihatkan alur kerja ke klien.
>   Saat klien sudah membayar, pindahkan ke VPS dengan [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md).
> - Di Vercel, selfie absen disimpan **tanpa watermark** waktu/lokasi (server Vercel tidak punya pengolah gambar).
>   Waktu, lokasi, dan foto tetap tercatat dan terenkripsi.
> - Ukuran lampiran maksimal **4 MB** (batas Vercel).
> - Tugas otomatis (resign yang jatuh tempo, cek audit, penyusutan aset tanggal 1) berjalan **sekali sehari**, pukul
>   00.20 WIB.
> - Koneksi ke database Supabase terenkripsi (TLS). Sertifikat Supabase tidak diverifikasi karena bukan sertifikat
>   publik; Vercel dan Supabase sama-sama berjalan di Amazon Web Services Eropa Barat (Irlandia).
> - Sistem berisi data contoh perusahaan (pegawai, absensi, pengajuan, gaji, keuangan, aset) supaya alur kerjanya
>   langsung terlihat.

Siapkan satu tab Notepad untuk menampung nilai-nilai yang akan disalin. **Jangan** simpan Notepad itu di folder
yang dibagikan, karena isinya password.

---

## 1. Database dan file: Supabase

1. Buka <https://supabase.com>, klik **Start your project**, lalu daftar dengan akun GitHub.
2. Klik **New project**:
   - **Name**: `altera`
   - **Database Password**: klik **Generate a password**, lalu **salin ke Notepad**. Password ini dipakai ALTERA.
   - **Region**: **West EU (Ireland)**. Server web Vercel juga di Dublin, jadi database harus di wilayah yang sama.
   - Klik **Create new project**, tunggu 1–2 menit.
3. Ambil **Project ID**: menu kiri **Project Settings** (ikon roda gigi) → **General** → salin **Project ID**
   (20 huruf kecil, mis. `abcdefghijklmnopqrst`).
4. Ambil alamat database: klik tombol **Connect** di bagian atas halaman proyek. Pada daftar koneksi, cari
   **Session pooler** (bukan "Direct connection"). Salin **host**-nya saja, bentuknya seperti
   `aws-0-ap-southeast-1.pooler.supabase.com`. Tidak perlu menyalin port, user, atau tulisan `postgresql://`.
5. Matikan Data API (ALTERA tidak memakainya, jadi lebih aman dimatikan): **Project Settings** → **Data API** →
   matikan **Enable Data API** → **Save**. Jika menu ini tidak ada, lewati langkah ini.
6. Buat dua bucket. Menu kiri **Storage** → **New bucket**:
   - nama `altera-privat`, **Public bucket: mati** → **Save**
   - nama `altera-publik`, **Public bucket: nyala** → **Save**

   Nama harus persis seperti itu. `altera-privat` untuk selfie, foto pegawai, dan lampiran (semuanya terenkripsi).
   `altera-publik` hanya untuk logo perusahaan.
7. Buat kunci S3: menu **Storage** → **S3** (atau **Settings** → **S3 Connection**).
   - Pastikan **S3 connection** dalam keadaan aktif.
   - Salin **Region** (mis. `ap-southeast-1`).
   - Di bagian **S3 Access Keys**, klik **New access key**, beri keterangan `altera`, lalu klik **Create**.
   - Salin **Access key ID** dan **Secret access key**. Secret hanya ditampilkan sekali.

Tabel ALTERA dibuat otomatis nanti, di area tersendiri (`altera` untuk pusat dan `tenant_zeta` untuk PT. Zeta Karya
CIGS). Tidak perlu membuat tabel apa pun di Supabase.

## 2. Web: Vercel

1. Buka <https://vercel.com/signup>, pilih **Hobby**, isi nama, lalu klik **Continue with GitHub** dan
   gunakan akun GitHub pemilik repo ALTERA.
2. Buat token: klik foto profil (kanan atas) → **Account Settings** → **Tokens**
   (atau langsung <https://vercel.com/account/tokens>).
   - **Token Name**: `github-altera`
   - **Scope**: akun Anda sendiri
   - **Expiration**: **No Expiration** (atau 1 tahun)
   - Klik **Create**, lalu salin token-nya. Token hanya ditampilkan sekali.

Proyek Vercel tidak perlu dibuat manual. Workflow GitHub membuatnya sendiri pada langkah 4.

## 3. Simpan rahasia di GitHub

Semua nilai di atas disimpan sebagai **secret** repo. Secret tidak bisa dibaca siapa pun, termasuk pengunjung repo,
dan tidak pernah tampil di log workflow.

1. Buka berkas isian <https://github.com/boundaryedge01-source/Z-Guard/blob/main/deploy/vercel/isian.env.example>,
   klik tombol **Copy raw file** (ikon dua kotak di kanan atas), lalu tempel ke Notepad baru.
2. Isi setiap baris yang kosong:

   | Baris | Isi dengan |
   | --- | --- |
   | `ALTERA_NAMA` | Nama alamat web: huruf kecil, angka, tanda minus. Mis. `altera-hris` |
   | `ZGUARD_OPERATOR_NAME` | Nama Anda |
   | `ZGUARD_OPERATOR_EMAIL` | Email Anda (untuk login panel pemilik) |
   | `ALTERA_OWNER_PASSWORD` | Password panel pemilik, minimal 12 karakter |
   | `ALTERA_ADMIN_EMAIL` | Email superadmin PT. Zeta Karya CIGS (boleh dibiarkan) |
   | `ALTERA_ADMIN_PASSWORD` | Password web admin, minimal 12 karakter |
   | `ALTERA_PEGAWAI_PASSWORD` | Password aplikasi pegawai contoh, minimal 12 karakter (boleh kosong: sama dengan password admin) |
   | `SUPABASE_PROJECT_REF` | Project ID (langkah 1.3) |
   | `SUPABASE_DB_HOST` | Host Session pooler (langkah 1.4) |
   | `SUPABASE_DB_PASSWORD` | Database Password (langkah 1.2) |
   | `SUPABASE_S3_REGION`, `SUPABASE_S3_KEY`, `SUPABASE_S3_SECRET` | Region, Access key ID, Secret access key (langkah 1.7) |

   Contoh baris yang sudah diisi: `SUPABASE_S3_REGION=ap-southeast-1`. Tidak perlu tanda kutip, dan jangan ada spasi di sekitar `=`.
3. Di repo GitHub, buka **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.
   - **Name**: `ALTERA_ENV`, **Secret**: tempel **seluruh** isi Notepad tadi (termasuk baris bertanda `#`) →
     **Add secret**.
   - Klik **New repository secret** lagi. **Name**: `VERCEL_TOKEN`, **Secret**: token Vercel (langkah 2.2) →
     **Add secret**.
4. Simpan Notepad berisi isian di tempat aman (mis. pengelola password), lalu hapus salinan lainnya.

## 4. Pasang

1. Di repo GitHub, buka tab **Actions** → di kiri pilih **Deploy Vercel** → **Run workflow** → **Run workflow**.
2. Tunggu sekitar 5–10 menit sampai tanda centang hijau. Workflow ini:
   - membuat proyek Vercel dan dua alamat web;
   - mengisi pengaturan server, termasuk kunci enkripsi yang dibuat acak;
   - membuat database, perusahaan **PT. Zeta Karya CIGS** beserta data contohnya, dan akun pemilik;
   - membangun lalu memasang web ke Vercel.
3. Klik hasil run tersebut. Di bagian bawah (**Summary**) ada tabel alamat panel pemilik, web admin, dan alamat
   server untuk APK.

Jika gagal, buka langkah yang merah. Pesan kesalahannya berbahasa Indonesia dan menyebut baris isian yang salah.
Perbaiki secret `ALTERA_ENV` (**Settings** → **Secrets and variables** → **Actions** → ikon pensil di `ALTERA_ENV`),
lalu jalankan ulang. Workflow aman dijalankan berkali-kali: data dan kunci yang sudah ada tidak ditimpa.

Setelah ini, setiap perubahan kode backend yang masuk ke `main` otomatis dipasang ulang oleh workflow yang sama.

## 5. Masuk pertama kali

| Siapa | Alamat | Login |
| --- | --- | --- |
| Pemilik | `https://<nama>.vercel.app/owner` | `ZGUARD_OPERATOR_EMAIL` + `ALTERA_OWNER_PASSWORD` |
| Superadmin perusahaan | `https://<nama>-zeta.vercel.app/admin` | `ALTERA_ADMIN_EMAIL` + `ALTERA_ADMIN_PASSWORD` |
| Pegawai (aplikasi Android) | APK dari langkah 6 | NIP `A0225` (pegawai) atau `A0100` (Danru, punya menu Approval), password `ALTERA_PEGAWAI_PASSWORD` di isian (bila kosong: sama dengan `ALTERA_ADMIN_PASSWORD`) |

Panel pemilik dan web admin **wajib verifikasi 2 langkah**. Saat login pertama akan muncul kode QR:

1. Pasang **Google Authenticator** (atau Microsoft Authenticator) di HP.
2. Di aplikasi itu, ketuk **+** → **Pindai kode QR**, arahkan ke layar.
3. Ketik 6 angka yang muncul di aplikasi ke kolom kode, lalu simpan **kode pemulihan** yang ditampilkan.

Web ini terbuka di internet, jadi pegawai contoh tidak memakai password bawaan. Untuk mengganti password mereka, ubah
`ALTERA_PEGAWAI_PASSWORD` di secret `ALTERA_ENV` lalu jalankan ulang workflow **Deploy Vercel**. Akun yang passwordnya
berubah harus login ulang di aplikasi.

### Akun uji untuk partner (opsional)

Buat secret GitHub terpisah **`ALTERA_REZA_PASSWORD`** (minimal 12 karakter, jangan password email atau password
admin), lalu jalankan ulang **Deploy Vercel**. Dua akun dibuat dengan password itu:

| Akses | Login | Peran |
| --- | --- | --- |
| Aplikasi HP | NIP `REZA01` | Satpam di area Head Office, atasan Danru `A0100` |
| Web admin | `reza@altera.id` | Admin HR (login pertama meminta pemasangan 2FA) |

Mengganti isi secret lalu deploy ulang akan mengganti password kedua akun. Setelah uji coba selesai, hapus secret itu
dan nonaktifkan kedua akun dari web admin (Data Pegawai dan Admin & Akun). Deploy berikutnya tidak mengaktifkannya lagi.

## 6. APK Android

1. Tab **Actions** → **Build APK** → **Run workflow**.
2. Isi:
   - **tenant**: `zeta`
   - **api_url**: alamat dari Summary langkah 4, mis. `https://altera-hris-zeta.vercel.app/api/v1`
3. Klik **Run workflow**. Tunggu sekitar 10 menit.
4. Buka hasil run → bagian **Artifacts** → unduh berkas APK (zip). Ekstrak, kirim `.apk` ke HP Android, lalu pasang
   (izinkan "pasang dari sumber tidak dikenal" bila diminta).

## 7. Simpan kunci enkripsi (penting)

Semua data pribadi (NIK, rekening, gaji, foto) dienkripsi dengan `DATA_ENCRYPTION_KEY`. Kunci ini dibuat otomatis
dan disimpan di Vercel. **Jika hilang, data terenkripsi tidak bisa dibuka lagi**, termasuk saat pindah ke VPS.

1. Buka <https://vercel.com>, pilih proyek `<nama>` → **Settings** → **Environment Variables**.
2. Cari `DATA_ENCRYPTION_KEY`, klik ikon mata untuk menampilkan, salin.
3. Simpan di pengelola password atau tulis di kertas yang disimpan aman. Simpan **terpisah** dari backup database.

## 8. Kalau ada masalah

| Gejala | Penyebab dan solusi |
| --- | --- |
| Workflow berhenti di "Periksa secret" dengan catatan "dilewati" | Secret `VERCEL_TOKEN` atau `ALTERA_ENV` belum ada. Ulangi langkah 3. |
| "VERCEL_TOKEN ditolak Vercel" | Token salah atau kedaluwarsa. Buat token baru (langkah 2.2), perbarui secret `VERCEL_TOKEN`. |
| "Alamat … tidak bisa dipakai" | Nama `ALTERA_NAMA` sudah dipakai orang lain di Vercel. Ganti nama di `ALTERA_ENV`, jalankan ulang. |
| "Tidak bisa terhubung ke database Supabase" | Periksa `SUPABASE_DB_HOST` (host **Session pooler**), `SUPABASE_DB_PASSWORD`, dan `SUPABASE_PROJECT_REF`. Lupa password: **Project Settings** → **Database** → **Reset database password**, lalu perbarui secret. |
| "SUPABASE_DB_HOST harus nama host…" | Yang disalin bukan host saja. Isi hanya bagian seperti `aws-0-ap-southeast-1.pooler.supabase.com`. |
| Logo atau foto tidak tersimpan | Periksa nama dua bucket Supabase dan tiga nilai `SUPABASE_S3_*`. |
| Aplikasi Android "tidak dapat terhubung" | `api_url` di Build APK harus alamat `-zeta` dan diakhiri `/api/v1`. |

Pindah ke VPS nanti: ikuti [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md). Versi VPS memakai MySQL, jadi
perusahaan klien sebaiknya dibuat baru di sana. Bila data dari Vercel perlu dibawa, minta bantuan pemindahan data
dan gunakan `DATA_ENCRYPTION_KEY` yang sama.
