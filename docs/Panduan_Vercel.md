# Panduan Pasang ALTERA di Vercel (gratis, tanpa kartu, cukup browser)

Panduan ini memasang ALTERA di internet tanpa VPS dan tanpa terminal. Semua dikerjakan dari browser di laptop
Windows. Waktunya sekitar 1 jam, sebagian besar untuk mendaftar akun.

| Bagian | Layanan | Biaya |
| --- | --- | --- |
| Web (panel pemilik, web admin, API aplikasi) | **Vercel**, paket Hobby | Rp0 |
| Database | **TiDB Cloud**, paket Starter | Rp0 |
| File (selfie absen, foto pegawai, lampiran, logo) | **Supabase Storage**, paket Free | Rp0 |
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
> - Sistem berisi data contoh perusahaan (pegawai, absensi, pengajuan, gaji, keuangan, aset) supaya alur kerjanya
>   langsung terlihat.

Siapkan satu tab Notepad untuk menampung nilai-nilai yang akan disalin. **Jangan** simpan Notepad itu di folder
yang dibagikan, karena isinya password.

---

## 1. Database: TiDB Cloud

1. Buka <https://tidbcloud.com>, klik **Sign Up**, lalu daftar dengan akun Google atau GitHub.
2. Setelah masuk, buat cluster: pilih paket **Starter** (gratis), region **Singapore**
   (`ap-southeast-1`), beri nama bebas (mis. `altera`), lalu klik **Create**. Tunggu sampai statusnya
   **Available**.
3. Di halaman cluster, klik tombol **Connect** (kanan atas).
4. Pada jendela yang muncul, pastikan **Connection Type** = **Public**. Klik **Generate Password** (atau
   **Reset Password**) dan salin password-nya. Password ini hanya ditampilkan sekali.
5. Salin ke Notepad:
   - **HOST**, mis. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`
   - **PORT**, biasanya `4000`
   - **USERNAME**, bentuknya `xxxxxxxx.root` (ada awalan acak sebelum `.root`, ikut disalin)
   - **PASSWORD** dari langkah 4

Database `altera` dan database tiap perusahaan dibuat otomatis nanti. Tidak perlu membuat apa pun di TiDB.

## 2. File: Supabase Storage

1. Buka <https://supabase.com>, klik **Start your project**, lalu daftar dengan akun GitHub.
2. Klik **New project**. Isi nama bebas (mis. `altera`), buat **Database Password** acak (tidak dipakai ALTERA,
   cukup disimpan), pilih region **Southeast Asia (Singapore)**, lalu klik **Create new project**. Tunggu 1–2 menit.
3. Buat dua bucket. Menu kiri **Storage** → **New bucket**:
   - nama `altera-privat`, **Public bucket: mati** → **Save**
   - nama `altera-publik`, **Public bucket: nyala** → **Save**

   Nama harus persis seperti itu. `altera-privat` untuk selfie, foto pegawai, dan lampiran (semuanya terenkripsi).
   `altera-publik` hanya untuk logo perusahaan.
4. Ambil **Project ID**: menu kiri **Project Settings** (ikon roda gigi) → **General** → salin **Project ID**
   (20 huruf kecil, mis. `abcdefghijklmnopqrst`).
5. Buat kunci S3: menu **Storage** → **S3** (atau **Settings** → **S3 Connection**).
   - Pastikan **S3 connection** dalam keadaan aktif.
   - Salin **Region** (mis. `ap-southeast-1`).
   - Di bagian **S3 Access Keys**, klik **New access key**, beri keterangan `altera`, lalu klik **Create**.
   - Salin **Access key ID** dan **Secret access key**. Secret hanya ditampilkan sekali.

## 3. Web: Vercel

1. Buka <https://vercel.com/signup>, pilih **Hobby**, isi nama, lalu klik **Continue with GitHub** dan
   gunakan akun GitHub pemilik repo ALTERA.
2. Buat token: klik foto profil (kanan atas) → **Account Settings** → **Tokens**
   (atau langsung <https://vercel.com/account/tokens>).
   - **Token Name**: `github-altera`
   - **Scope**: akun Anda sendiri
   - **Expiration**: **No Expiration** (atau 1 tahun)
   - Klik **Create**, lalu salin token-nya. Token hanya ditampilkan sekali.

Proyek Vercel tidak perlu dibuat manual. Workflow GitHub membuatnya sendiri pada langkah 5.

## 4. Simpan rahasia di GitHub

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
   | `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | Dari TiDB (langkah 1) |
   | `SUPABASE_PROJECT_REF` | Project ID Supabase (langkah 2.4) |
   | `SUPABASE_S3_REGION`, `SUPABASE_S3_KEY`, `SUPABASE_S3_SECRET` | Region, Access key ID, Secret access key (langkah 2.5) |

   Contoh baris yang sudah diisi: `DB_PORT=4000`. Tidak perlu tanda kutip, dan jangan ada spasi di sekitar `=`.
3. Di repo GitHub, buka **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.
   - **Name**: `ALTERA_ENV`, **Secret**: tempel **seluruh** isi Notepad tadi (termasuk baris bertanda `#`) →
     **Add secret**.
   - Klik **New repository secret** lagi. **Name**: `VERCEL_TOKEN`, **Secret**: token Vercel (langkah 3.2) →
     **Add secret**.
4. Simpan Notepad berisi isian di tempat aman (mis. pengelola password), lalu hapus salinan lainnya.

## 5. Pasang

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

## 6. Masuk pertama kali

| Siapa | Alamat | Login |
| --- | --- | --- |
| Pemilik | `https://<nama>.vercel.app/owner` | `ZGUARD_OPERATOR_EMAIL` + `ALTERA_OWNER_PASSWORD` |
| Superadmin perusahaan | `https://<nama>-zeta.vercel.app/admin` | `ALTERA_ADMIN_EMAIL` + `ALTERA_ADMIN_PASSWORD` |
| Pegawai (aplikasi Android) | APK dari langkah 7 | NIP `A0225` (pegawai) atau `A0100` (Danru, punya menu Approval), password `password` |

Panel pemilik dan web admin **wajib verifikasi 2 langkah**. Saat login pertama akan muncul kode QR:

1. Pasang **Google Authenticator** (atau Microsoft Authenticator) di HP.
2. Di aplikasi itu, ketuk **+** → **Pindai kode QR**, arahkan ke layar.
3. Ketik 6 angka yang muncul di aplikasi ke kolom kode, lalu simpan **kode pemulihan** yang ditampilkan.

Password `password` milik pegawai contoh sengaja sederhana untuk presentasi. Ganti dari web admin (menu **Pegawai**)
bila sistem mulai dipakai orang lain.

## 7. APK Android

1. Tab **Actions** → **Build APK** → **Run workflow**.
2. Isi:
   - **tenant**: `zeta`
   - **api_url**: alamat dari Summary langkah 5, mis. `https://altera-hris-zeta.vercel.app/api/v1`
3. Klik **Run workflow**. Tunggu sekitar 10 menit.
4. Buka hasil run → bagian **Artifacts** → unduh berkas APK (zip). Ekstrak, kirim `.apk` ke HP Android, lalu pasang
   (izinkan "pasang dari sumber tidak dikenal" bila diminta).

## 8. Simpan kunci enkripsi (penting)

Semua data pribadi (NIK, rekening, gaji, foto) dienkripsi dengan `DATA_ENCRYPTION_KEY`. Kunci ini dibuat otomatis
dan disimpan di Vercel. **Jika hilang, data terenkripsi tidak bisa dibuka lagi**, termasuk saat pindah ke VPS.

1. Buka <https://vercel.com>, pilih proyek `<nama>` → **Settings** → **Environment Variables**.
2. Cari `DATA_ENCRYPTION_KEY`, klik ikon mata untuk menampilkan, salin.
3. Simpan di pengelola password atau tulis di kertas yang disimpan aman. Simpan **terpisah** dari backup database.

## 9. Kalau ada masalah

| Gejala | Penyebab dan solusi |
| --- | --- |
| Workflow berhenti di "Periksa secret" dengan catatan "dilewati" | Secret `VERCEL_TOKEN` atau `ALTERA_ENV` belum ada. Ulangi langkah 4. |
| "VERCEL_TOKEN ditolak Vercel" | Token salah atau kedaluwarsa. Buat token baru (langkah 3.2), perbarui secret `VERCEL_TOKEN`. |
| "Alamat … tidak bisa dipakai" | Nama `ALTERA_NAMA` sudah dipakai orang lain di Vercel. Ganti nama di `ALTERA_ENV`, jalankan ulang. |
| Gagal di langkah database | Periksa `DB_HOST`, `DB_USERNAME` (termasuk awalan sebelum `.root`), dan `DB_PASSWORD`. |
| Logo atau foto tidak tersimpan | Periksa nama dua bucket Supabase dan tiga nilai `SUPABASE_S3_*`. |
| Aplikasi Android "tidak dapat terhubung" | `api_url` di Build APK harus alamat `-zeta` dan diakhiri `/api/v1`. |

Pindah ke VPS nanti: ikuti [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md), lalu pindahkan database TiDB dengan
fitur **Export** di TiDB Cloud dan gunakan `DATA_ENCRYPTION_KEY` yang sama.
