# Panduan Login Google dan 2FA

Tombol **Lanjutkan dengan Google** tampil di web admin, panel pemilik, dan aplikasi HP setelah langkah di bawah
selesai. Sebelum itu, login email/NIP dan password tetap berjalan seperti biasa.

Waktu: sekitar 10 menit. Biaya: gratis.

## A. Buat klien OAuth di Google Cloud

Pakai proyek yang sama dengan Firebase (**altera-apk**).

1. Buka <https://console.cloud.google.com/auth/overview>, pastikan proyek di kiri atas adalah **altera-apk**.
   Bila muncul tombol **Get started**, klik.
2. **Branding**
   - App name: `ALTERA`
   - User support email: email Anda
   - **App domain** (wajib agar aplikasi bisa diterbitkan):
     - Application home page: `https://altera-solusi-indonesia.vercel.app`
     - Application privacy policy link: `https://altera-solusi-indonesia.vercel.app/kebijakan-privasi`
     - Application terms of service link: boleh dikosongkan.
   - **Authorized domains**, klik **Add domain** dua kali:
     - `altera-solusi-indonesia.vercel.app`
     - `altera-solusi-indonesia-zeta.vercel.app`
   - Developer contact information: email Anda.
   - Klik **Save**.
3. **Audience**
   - User type: **External**.
   - Klik **Publish app**, lalu **Confirm**. Status berubah menjadi *In production*.
   - Kita hanya meminta email dan profil dasar, jadi Google tidak meminta verifikasi aplikasi.
4. **Clients → Create client**
   - Application type: **Web application**
   - Name: `ALTERA web`
   - **Authorized redirect URIs**, klik **Add URI** dua kali dan isi persis:
     - `https://altera-solusi-indonesia-zeta.vercel.app/auth/google/callback`
     - `https://altera-solusi-indonesia.vercel.app/auth/google/callback`
   - Klik **Create**.
5. Jendela berisi **Client ID** dan **Client secret** muncul. Biarkan terbuka untuk langkah B.
   Jangan kirim keduanya lewat chat.

Ada perusahaan baru dengan alamat web lain? Tambahkan `https://<alamat-web>/auth/google/callback` ke daftar
Authorized redirect URIs di klien yang sama.

## B. Simpan di GitHub

1. Buka repo di GitHub → **Settings → Secrets and variables → Actions → New repository secret**.
2. Buat dua secret:

   | Name | Secret |
   | --- | --- |
   | `GOOGLE_OAUTH_CLIENT_ID` | Client ID (berakhiran `.apps.googleusercontent.com`) |
   | `GOOGLE_OAUTH_CLIENT_SECRET` | Client secret |

3. Buka **Actions → Deploy Vercel → Run workflow**. Di log langkah persiapan muncul `Login Google: aktif`.
   Nilai secret tidak pernah dicetak.

APK tidak perlu dibangun ulang karena login Google memakai browser. Cukup pakai APK versi ini atau yang lebih baru.

## C. Cara pakai

### Web admin dan panel pemilik

- Akun yang emailnya sama dengan akun Google langsung bisa klik **Lanjutkan dengan Google**. Pada login pertama
  akun Google tersambung otomatis.
- Email berbeda? Masuk dengan password, buka menu avatar → **Profil** → **Hubungkan akun Google**.
- Setelah memilih akun Google, kode 2FA dari Google Authenticator tetap diminta.

### Aplikasi HP (pegawai)

1. Masuk dengan NIP dan password.
2. Buka **Profil → Keamanan → Akun Google → Hubungkan**, lalu pilih akun Google.
3. Berikutnya cukup ketuk **Lanjutkan dengan Google** di halaman masuk.

### 2FA di aplikasi HP

- **Atasan** (punya anak buah, atau punya peran superadmin, admin HR, admin payroll, supervisor, finance) wajib
  memasang 2FA. Setelah masuk, aplikasi langsung membuka halaman **Pasang 2FA**:
  1. Pasang Google Authenticator dari Play Store.
  2. Di Google Authenticator ketuk **+ → Masukkan kunci penyiapan**, tempel kunci yang disalin dari aplikasi,
     pilih **Berbasis waktu**.
  3. Ketik kode 6 angka, lalu catat 8 kode pemulihan.
  - Admin yang sudah memakai 2FA di web cukup memakai kode yang sama. Tidak perlu memasang lagi.
- **Satpam** boleh memasang dari **Profil → Keamanan → Verifikasi 2 langkah**, dan boleh mematikannya lagi.

### HP hilang

- Pakai salah satu kode pemulihan di layar kode (**HP hilang? Pakai kode pemulihan**).
- Kode pemulihan juga hilang: admin membuka web admin → **Admin & Akun** → filter **Jenis akun: Hanya aplikasi pegawai** → menu **Keamanan** di
  baris pegawai → **Reset 2FA**. Pegawai masuk lagi dengan NIP dan memasang ulang.
- Menu yang sama punya **Lepas akun Google**, misalnya bila pegawai berganti akun Google.

## D. Masalah umum

| Pesan | Penyebab dan cara membereskan |
| --- | --- |
| Tombol Google tidak muncul | Secret belum diisi atau Deploy Vercel belum dijalankan ulang (langkah B). |
| `Error 400: redirect_uri_mismatch` di halaman Google | Alamat di Authorized redirect URIs tidak persis sama. Cek `https://`, tanpa garis miring di akhir. |
| "Akun Google ini belum tersambung" | Akun Google belum dihubungkan. Masuk dengan NIP atau password dulu, lalu hubungkan dari Profil. |
| "Akun Google ini sudah tersambung ke akun lain" | Satu akun Google hanya untuk satu akun. Lepas dulu dari akun lama (admin: menu Keamanan). |
| "Kode tidak cocok" saat memasang 2FA | Jam HP tidak otomatis. Buka Setelan → Tanggal & waktu → nyalakan **Otomatis**, lalu coba kode terbaru. |
| `Access blocked: app has not completed verification` | Aplikasi masih *Testing*. Kembali ke langkah A.3 dan klik **Publish app**. |
| Tombol **Publish app** abu-abu | Isian App domain di langkah A.2 (beranda, kebijakan privasi, authorized domains) belum lengkap. |
