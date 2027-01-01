# Panduan uji coba: absensi, patroli QR, dan laporan pos

Panduan ini untuk mencoba alur lengkap dengan data contoh PT. Zeta Karya CIGS, memakai web admin di Vercel
dan APK dari GitHub Actions. Tidak perlu mencetak QR: cukup tampilkan di layar laptop lalu pindai dari HP.

| Yang dipakai | Alamat / cara |
|---|---|
| Web admin | `https://altera-solusi-indonesia-zeta.vercel.app/admin` |
| APK | GitHub → tab **Actions** → **Build APK** → run teratas yang hijau → bagian **Artifacts** → unduh `zeta-apk-...` (file zip berisi APK) |
| Akun satpam | NIP **A0225** (Sarifudin, shift CMO Pagi 08.00–20.00, area Head Office) |
| Akun atasan (Danru) | NIP **A0100** (Budi Santoso) |
| Password pegawai | Sesuai daftar akun demo yang sudah Anda terima (tidak ditulis di sini karena repo ini publik) |

Shift CMO Pagi berpatroli 3 kali: **ronde 1** 08.00–12.00, **ronde 2** 12.00–16.00, **ronde 3** 16.00–20.00 WIB.
Jadi uji coba patroli dilakukan antara pukul 08.00 dan 20.00 WIB.

Idealnya pakai 2 HP (satu untuk satpam, satu untuk Danru). Dengan 1 HP juga bisa: keluar lalu masuk dengan akun lain
(menu **Profil** → **Keluar**).

## 1. Sekali saja: pindahkan titik area ke lokasi Anda

Absen hanya bisa dilakukan di dalam radius area. Data contoh memakai alamat Head Office di Cilandak, jadi untuk uji
dari tempat lain, pindahkan dulu titiknya:

1. Buka Google Maps di laptop, klik kanan lokasi Anda, lalu klik angka koordinat paling atas (otomatis tersalin),
   misalnya `-6.2915, 106.8075`.
2. Web admin → **Master Data** → **Area** → **Head Office** → **Ubah**.
3. Isi **Latitude** dengan angka pertama, **Longitude** dengan angka kedua, **Radius** `300`. Simpan.

Kembalikan ke alamat asli setelah uji coba selesai.

## 2. Tampilkan QR titik patroli di laptop

1. Web admin → **Patroli** → **Titik Patroli** → tombol **Cetak QR per area** → pilih **Head Office**.
2. Terbuka PDF berisi 4 halaman: Tembok Utara, Tembok Timur, Tembok Selatan, Tembok Barat. Biarkan terbuka di layar;
   satu halaman = satu titik.

Untuk dipasang sungguhan, cetak PDF yang sama di kertas A4 lalu tempel di tiap titik. Bila QR hilang atau difoto orang,
buka titiknya lalu tekan **Buat ulang kode**. QR lama otomatis tidak berlaku.

## 3. Pasang APK

Ekstrak zip dari Artifacts, kirim file `.apk` ke HP, lalu buka. Bila Android menolak, izinkan "Instal dari sumber
tidak dikenal" untuk aplikasi yang membuka file itu. Bila sudah ada versi lama, instal di atasnya (data login tetap).

Saat pertama masuk, izinkan **notifikasi**, **kamera**, dan **lokasi**.

## 4. Skenario satpam (A0225)

1. Masuk dengan NIP `A0225`.
2. **Absen Masuk**: ambil selfie, lalu kirim.
3. Kartu **Patroli** di beranda menampilkan ronde yang sedang berjalan, misalnya "Ronde 2 dari 3 · 12:00–16:00",
   dan jumlah titik yang sudah dipindai. Tekan **Pindai titik patroli**.
4. Arahkan kamera ke QR **Tembok Utara** di layar laptop. Nama titik langsung muncul.
5. Ambil foto dengan kamera belakang (wajib), isi catatan bila perlu, lalu **Kirim**. Waktu dan lokasi tercatat
   otomatis.
6. Pilih **Pindai titik berikutnya**, lalu pindai **Tembok Timur**. Kali ini nyalakan **Ada kejanggalan?**, tulis
   misalnya "Ada jejak kaki sepatu di sisi tembok timur", ambil foto, lalu kirim. Aplikasi membuat **Temuan** yang langsung
   masuk ke Danru.
7. Pindai juga Tembok Selatan dan Tembok Barat. Kartu patroli menunjukkan 4/4 titik, ronde ini selesai.

Yang akan ditolak, dengan pesan yang jelas:
- memindai sebelum absen masuk;
- memindai QR yang sama dua kali dalam satu ronde;
- memindai di luar jam ronde;
- QR milik area lain (misalnya QR BNA Office).

**Pengingat patroli.** Setelah absen masuk, HP menjadwalkan pengingat di awal tiap ronde berikutnya dan 30 menit
sebelum ronde berakhir. Pengingat tetap berbunyi walau aplikasi ditutup dan tidak butuh internet.

## 5. Skenario Danru (A0100): beri perintah

1. Masuk dengan NIP `A0100` (HP kedua, atau keluar dulu dari akun satpam).
2. Di beranda ada menu **Laporan Pos** dengan tanda "1 temuan terbuka", dan menu **Patroli Tim** berisi ronde anak buah
   hari ini (filter **Perlu dicek** menampilkan ronde yang terlewat, sebagian, atau ada kejanggalan).
3. Buka temuan jejak sepatu. Terlihat foto, catatan, dan tautan ke ronde patrolinya.
4. Di kolom bawah tulis perintah, misalnya "Periksa area belakang tembok timur, foto hasilnya", lalu kirim
   (**Beri perintah**).

## 6. Satpam menindaklanjuti, Danru menutup

1. Satpam membuka temuan yang sama (dari notifikasi, atau menu **Laporan Pos**). Perintah Danru tampil di riwayat.
2. Satpam menulis tindak lanjut, misalnya "Sudah dicek, pagar belakang aman", tambahkan foto dengan tombol kamera, lalu
   kirim (**Laporkan tindak lanjut**).
3. Danru membuka temuan lalu tekan **Tandai selesai** di kanan atas. Catatan penutup boleh dikosongkan.

## 7. Laporan informasi

1. Satpam: beranda → **Kirim laporan** → pilih **Informasi**.
2. Pilih tujuan: **Semua petugas pos** (satpam lain di Head Office + Danru) atau **Atasan saja**.
3. Isi, misalnya "Ada paket atas nama Pak Hendra di pos depan", foto boleh, lalu kirim.

## 8. Permintaan barang

1. Satpam: beranda → **Minta barang** → isi "Baterai senter AA", jumlah `4`, satuan `pcs`, alasan "Senter pos mati" →
   kirim.
2. Danru: menu **Approval** → buka permintaan → **Setujui**.
3. Danru di aplikasi (buka permintaan yang sudah disetujui) atau admin di web (**Laporan Pos** → **Permintaan Barang**)
   menekan **Tandai sudah dikirim**.
4. Satpam membuka permintaannya lalu menekan **Barang sudah diterima**.

## 9. Cek di web admin

- **Dasbor**: absensi hari ini, patroli hari ini (ronde selesai, terlewat, temuan terbuka), dan permintaan yang menunggu.
- **Patroli** → **Riwayat Patroli**: tiap ronde berisi foto tiap titik, jam, catatan, dan jarak dari titik. Bisa
  difilter dan diekspor ke Excel.
- **Laporan Pos** → **Laporan & Temuan**: temuan yang sama beserta perintah dan tindak lanjutnya. Admin juga bisa memberi perintah
  dan menutup temuan dari sini.

## 10. Notifikasi dari server (Firebase)

Tanpa Firebase, semuanya tetap berjalan: pengingat patroli tetap bunyi, dan laporan atau perintah baru terlihat saat
aplikasi dibuka (juga di menu **Notifikasi**). Dengan Firebase, temuan, perintah, dan persetujuan langsung muncul di HP
walau aplikasi ditutup. Pengaturannya sekali saja, sekitar 10 menit, gratis:

**A. Buat proyek dan aplikasi Android**
1. Buka `https://console.firebase.google.com` dengan akun Google Anda → **Create a project** → nama, misalnya
   `altera` → Google Analytics boleh dimatikan → **Create project**.
2. Di halaman proyek, tekan ikon **Android** (Add app). **Android package name**: `id.co.zetakarya.altera`.
   Nama panggilan boleh `ALTERA Zeta`. Tekan **Register app**.
3. Tekan **Download google-services.json**. Langkah berikutnya di layar Firebase (menambahkan SDK) **lewati saja**:
   sudah dikerjakan oleh build.

**B. Simpan untuk build APK**
1. GitHub → repo Z-Guard → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.
2. Name: `GOOGLE_SERVICES_JSON`. Secret: buka file `google-services.json` dengan Notepad, salin seluruh isinya, tempel.
   Simpan.

**C. Kunci server untuk mengirim notifikasi**
1. Firebase → ikon roda gigi → **Project settings** → tab **Service accounts** → **Generate new private key** →
   **Generate key**. Sebuah file `.json` terunduh.
2. GitHub → **New repository secret**. Name: `FCM_SERVICE_ACCOUNT`. Secret: seluruh isi file tadi. Simpan.
3. File kunci ini rahasia: jangan dikirim lewat chat atau email, dan hapus dari folder Download setelah disimpan.

**D. Terapkan**
1. GitHub → **Actions** → **Deploy Vercel** → **Run workflow**. Di ringkasan log tertulis "Notifikasi Firebase: aktif".
2. GitHub → **Actions** → **Build APK** → **Run workflow** (tenant `zeta`). Di Summary tertulis "Firebase aktif".
3. Instal APK baru di HP, lalu masuk ulang. HP otomatis mendaftarkan diri untuk menerima notifikasi.

## Bila ada kendala

| Pesan / gejala | Penyebab dan jalan keluar |
|---|---|
| "Anda berada di luar radius area Head Office" | Titik area belum dipindah ke lokasi Anda (langkah 1), atau GPS HP belum akurat. Tunggu beberapa detik di luar ruangan. |
| "Absen masuk dulu sebelum patroli." | Satpam belum absen masuk hari ini. |
| "Belum waktunya patroli..." / "Semua ronde patroli shift ini sudah lewat." | Uji di luar 08.00–20.00 WIB. |
| "Shift Anda tidak punya jadwal patroli" | Akun bukan shift CMO Pagi/Malam di Head Office. Pakai A0225. |
| "QR ini milik area ..." | QR dari area lain. Pakai PDF area Head Office. |
| "QR ini bukan titik patroli yang aktif" | QR lama (sudah dibuat ulang) atau bukan QR ALTERA. Cetak ulang dari web admin. |
| "Titik ... sudah dipindai di ronde ..." | Memang sudah. Pindai titik lain atau tunggu ronde berikutnya. |
| "Terdeteksi lokasi palsu (fake GPS)" | Matikan aplikasi pengubah lokasi di HP. |
| Kamera pemindai hitam | Izin kamera ditolak. Android → Setelan → Aplikasi → ALTERA → Izin → Kamera. |
| Pengingat tidak bunyi | Izin notifikasi ditolak, atau mode hemat baterai mematikan aplikasi. Izinkan notifikasi dan set baterai ALTERA ke "Tidak dibatasi". |
| Notifikasi laporan tidak muncul saat aplikasi ditutup | Firebase belum diatur (bagian 10), atau APK dibangun sebelum secret diisi. |
