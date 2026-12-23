# Panduan Deploy Z-Guard untuk Pemula (Windows)

Panduan ini membawa Z-Guard dari GitHub ke internet sampai bisa dipakai pegawai, **tanpa perlu paham pemrograman**.
Anda hanya perlu menyalin-tempel beberapa perintah. Waktu total sekitar 1–2 jam (kebanyakan menunggu).

Hasil akhirnya:

| Yang didapat | Alamat (contoh, domain `zguard.id`) |
| --- | --- |
| Panel pemilik (Anda, mengelola semua perusahaan penyewa) | `https://zguard.id/owner` |
| Web admin PT. Zeta Karya CIGS (HR, payroll, supervisor) | `https://zeta.zguard.id/admin` |
| Aplikasi Android pegawai | file APK, server `https://zeta.zguard.id/api/v1` |

Di seluruh panduan, ganti `zguard.id` dengan domain Anda dan `IP_VPS` dengan alamat IP server Anda.

---

## Langkah 1. Sewa VPS dan beli domain

**VPS** adalah komputer sewaan di pusat data yang menyala 24 jam. Z-Guard berjalan di sana.

> **Belum punya modal atau kartu kredit/debit?** Pakai [Panduan Pasang Gratis di Laptop](Panduan_Gratis_Laptop.md):
> laptop Windows Anda menjadi server, dengan domain gratis dan Cloudflare Tunnel (Rp0).
>
> **Hanya untuk presentasi ke calon client?** Pakai [Demo Codespaces](Demo_Codespaces.md): gratis, cukup browser,
> data contoh lengkap.

Pilih paket dengan spesifikasi ini:

| Pilihan | Isi |
| --- | --- |
| Sistem operasi | **Ubuntu 24.04** (bukan Windows, bukan CentOS) |
| CPU / RAM | minimal **2 vCPU / 4 GB RAM** (cukup untuk ±10 perusahaan kecil–menengah) |
| Disk | minimal **60 GB SSD** |
| Lokasi | Indonesia atau Singapura (supaya cepat dari HP pegawai) |

Contoh penyedia: IDCloudHost, Biznet Gio, Dewaweb (Indonesia); DigitalOcean, Vultr (pilih region Singapura).
Perkiraan biaya Rp150–300 ribu per bulan.

Setelah VPS jadi, penyedia mengirim **alamat IP** (mis. `103.150.10.20`) dan **password root**. Catat keduanya.

**Domain** adalah nama alamat web, mis. `zguard.id` atau `zetaguard.com`. Beli di penyedia domain (Niagahoster,
Rumahweb, IDCloudHost, Domainesia, Cloudflare, dll.). Perkiraan Rp150–300 ribu per tahun. Domain `.id` / `.co.id`
butuh dokumen (KTP/akta); `.com` paling mudah.

## Langkah 2. Arahkan domain ke VPS (DNS)

Masuk ke panel penyedia domain, cari menu **DNS** / **DNS Management** / **Kelola DNS**, lalu buat **dua record**:

| Tipe | Nama / Host | Nilai / Points to | TTL |
| --- | --- | --- | --- |
| A | `@` | `IP_VPS` | bawaan / 300 |
| A | `*` | `IP_VPS` | bawaan / 300 |

- `@` artinya domain itu sendiri (`zguard.id`).
- `*` artinya semua subdomain (`zeta.zguard.id`, `acme.zguard.id`, dst.), jadi perusahaan penyewa baru langsung
  punya alamat tanpa mengatur DNS lagi.
- Hapus record A lama untuk `@` bila ada (biasanya mengarah ke "parkir" penyedia domain).
- Memakai **Cloudflare**? Matikan awan oranye (pilih **DNS only** / awan abu-abu) untuk kedua record.

Cek apakah sudah aktif. Di Windows, klik Start, ketik **PowerShell**, buka, lalu ketik:

```powershell
nslookup zeta.zguard.id
```

Sudah benar bila bagian *Address* menampilkan `IP_VPS`. Biasanya aktif dalam 5–30 menit, paling lama 24 jam.
Anda boleh lanjut ke langkah 3 sambil menunggu.

## Langkah 3. Masuk ke VPS dari Windows

Buka **PowerShell** lalu ketik (ganti `IP_VPS`):

```powershell
ssh root@IP_VPS
```

- Pertama kali muncul pertanyaan `Are you sure you want to continue connecting (yes/no)?` → ketik `yes`, Enter.
- Masukkan password root. **Saat mengetik password, tidak ada tanda apa pun yang muncul**; itu normal. Ketik saja,
  lalu Enter.
- Berhasil bila tampil baris seperti `root@namaserver:~#`. Mulai sekarang perintah diketik di jendela ini.

Tips: untuk menempel (paste) di PowerShell, **klik kanan** di jendela.

> Penyedia memberi user selain `root` (mis. `ubuntu`)? Pakai `ssh ubuntu@IP_VPS`. Perintah di langkah 4 sudah
> memakai `sudo`, jadi tetap berjalan.

## Langkah 4. Pasang Z-Guard (satu perintah)

Salin perintah ini, tempel di jendela server, lalu Enter:

```bash
curl -fsSL https://raw.githubusercontent.com/boundaryedge01-source/Z-Guard/main/deploy/install.sh | sudo bash
```

Skrip akan bertanya beberapa hal. Tekan Enter untuk memakai jawaban dalam `[kurung]`:

| Pertanyaan | Contoh jawaban |
| --- | --- |
| Domain utama | `zguard.id` |
| Email Anda (untuk sertifikat HTTPS) | email aktif Anda |
| Nama Anda | `Sudes` |
| Email login panel pemilik | Enter (sama dengan email di atas) |
| Kode perusahaan pertama | Enter → `zeta` (alamatnya jadi `zeta.zguard.id`) |
| Nama perusahaan pertama | Enter → `PT. Zeta Karya CIGS` |
| Email login HR/superadmin perusahaan | email HR, atau Enter |

Lalu tunggu **5–15 menit**. Bila DNS belum aktif, skrip memberi peringatan dan menanyakan apakah tetap lanjut;
jawab `y`. HTTPS akan aktif sendiri setelah DNS benar.

Di akhir tampil **alamat, email, dan password** untuk panel pemilik dan web admin perusahaan. Data itu juga disimpan
di server; lihat lagi kapan saja dengan:

```bash
cat /root/zguard-akun.txt
```

**Salin data login itu ke tempat aman** (mis. pengelola password atau catatan pribadi).

Skrip juga membuat **kunci enkripsi data** (`DATA_ENCRYPTION_KEY`) yang mengunci data pribadi pegawai dan foto.
Lihat, salin ke pengelola password, lalu hapus filenya dari server:

```bash
cat /root/zguard-kunci-data.txt
```

```bash
shred -u /root/zguard-kunci-data.txt
```

> Kunci ini **wajib disimpan**. Bila server rusak, backup hanya bisa dibuka dengan kunci yang sama.

Perintah yang sama boleh dijalankan ulang kapan saja (mis. bila terputus di tengah jalan). Data dan password yang
sudah ada tidak akan ditimpa.

## Langkah 5. Coba buka

1. Pasang aplikasi authenticator di HP (Google Authenticator, Microsoft Authenticator, atau sejenisnya).
   Login web admin dan panel pemilik **wajib 2FA**.
2. Buka `https://zguard.id/owner` di browser, login dengan akun **panel pemilik**. Saat pertama login muncul
   halaman **Aktifkan autentikasi dua faktor** → **Aktifkan** → pindai kode QR dengan aplikasi authenticator → isi
   kode 6 digit dan password → **Selanjutnya**. Simpan **kode pemulihan** yang tampil (klik *unduh*), lalu
   **Aktifkan aplikasi authenticator**. Login berikutnya selalu meminta kode 6 digit dari HP.
   Di panel ini Anda mendaftarkan perusahaan penyewa berikutnya, mengatur masa sewa, kuota pegawai, dan logo.
3. Buka `https://zeta.zguard.id/admin`, login dengan akun **web admin**, pasang 2FA dengan cara yang sama.
4. **Ganti password**: klik inisial nama di pojok kanan atas → **Profil** → isi password baru → Simpan.
   Lakukan di kedua panel.
5. Isi data awal di web admin, berurutan: **Master Data** (cabang, departemen, jabatan, klien, area + titik GPS,
   shift) → **Data Pegawai** (bisa import Excel; unduh templatenya di halaman itu). Akun aplikasi pegawai dibuat
   otomatis: login = NIP, passwordnya ditampilkan saat pegawai disimpan dan bisa direset dari daftar pegawai.

Halaman belum bisa dibuka atau muncul peringatan sertifikat? Lihat [Masalah umum](#masalah-umum).

## Langkah 6. Membuat aplikasi Android (APK)

APK dibuat otomatis oleh GitHub; Anda tidak perlu memasang Android Studio.

### 6a. Buat kunci tanda tangan (sekali saja)

Kunci ini "tanda tangan" aplikasi. Setiap pembaruan APK harus ditandatangani kunci yang sama; kalau kunci hilang,
pegawai harus menghapus aplikasi lama sebelum bisa memasang versi baru. Di jendela server:

```bash
sudo /opt/zguard/deploy/android-key.sh
```

Skrip menampilkan **4 pasang NAMA dan isi**. Biarkan jendela itu terbuka.

### 6b. Simpan kunci di GitHub

1. Buka `https://github.com/boundaryedge01-source/Z-Guard` (login sebagai pemilik repository).
2. **Settings** → menu kiri **Secrets and variables** → **Actions** → tombol **New repository secret**.
3. Buat 4 secret, satu per satu:
   - **Name**: teks setelah `NAMA:` (mis. `ANDROID_KEYSTORE_BASE64`)
   - **Secret**: baris di bawahnya. Untuk `ANDROID_KEYSTORE_BASE64` isinya satu baris yang sangat panjang;
     salin seluruhnya (blok dengan mouse dari awal sampai akhir baris; di PowerShell, teks yang diblok otomatis tersalin
     saat Anda klik kanan).
   - **Add secret**.
4. Hasil akhirnya ada 4 secret: `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`,
   `ANDROID_KEY_PASSWORD`.

Cadangkan juga kuncinya ke laptop. Di **PowerShell baru di laptop** (bukan di jendela server):

```powershell
scp -r root@IP_VPS:/root/zguard-android $HOME\Documents\zguard-android
```

### 6c. Jalankan build

1. Di halaman repository GitHub, buka tab **Actions** → di kiri pilih **Build APK** → tombol **Run workflow**.
2. Isi:
   - **Kode perusahaan**: `zeta`
   - **Domain utama server**: `zguard.id` (domain Anda)
   - **format**: `apk`
3. Klik **Run workflow** hijau. Tunggu ±10–20 menit sampai tanda centang hijau.
4. Klik nama build itu → bagian **Artifacts** di bawah → unduh `zeta-apk-...`. Hasilnya file `.zip`; ekstrak, di
   dalamnya ada `z-guard.apk`.

### 6d. Pasang di HP dan bagikan

1. Kirim file `.apk` ke HP (WhatsApp ke diri sendiri, Google Drive, atau kabel USB).
2. Buka file itu di HP. Android akan meminta izin **Instal aplikasi tidak dikenal** untuk aplikasi yang membuka
   file (mis. WhatsApp/Files) → izinkan → **Instal**.
3. Login dengan NIP pegawai dan passwordnya.
4. Bagikan APK yang sama ke semua pegawai (grup WhatsApp, Google Drive). Untuk Play Store, pilih format `aab` di
   langkah 6c lalu unggah di Google Play Console.

Mengganti nama aplikasi, warna, atau ikon: ubah `mobile/tenants/zeta/tenant.json` di GitHub (buka file → ikon pensil
→ **Commit changes**), lalu jalankan build lagi. **Jangan ubah `application_id`** setelah APK dibagikan.
Logo di layar login mengikuti logo yang diunggah di panel pemilik, tanpa build ulang.

## Langkah 7. Memperbarui Z-Guard

Bila ada versi baru di GitHub, masuk ke server (langkah 3) lalu:

```bash
sudo /opt/zguard/deploy/update.sh
```

Skrip membuat backup dulu, mengambil versi terbaru, lalu menyalakan ulang server (±5 menit; selama itu web dan
aplikasi sebentar tidak bisa dibuka). Bila skrip menampilkan "Kunci enkripsi data baru dibuat", simpan isi
`/root/zguard-kunci-data.txt` seperti di langkah 4. Bila aplikasi Android ikut berubah, jalankan juga **Build APK** (langkah 6c)
dan bagikan APK barunya.

## Langkah 8. Backup

Server otomatis mem-backup **setiap hari**: semua database dan file (selfie, foto, lampiran) ke
`/var/backups/zguard`, disimpan 7 hari. Backup manual kapan saja:

```bash
sudo /opt/zguard/deploy/backup.sh
```

Data pribadi dan foto di dalam backup terenkripsi. Untuk memulihkannya Anda butuh **kunci enkripsi data** dari
langkah 4 (bukan bagian dari backup). Pastikan kunci itu tersimpan di pengelola password.

### 8a. Kirim salinan otomatis ke Google Drive

Backup di server ikut hilang bila VPS rusak. Karena itu, sambungkan server ke Google Drive Anda sekali saja. Setelah
itu, setiap backup harian langsung dikirim ke sana dan disimpan 30 hari.

1. Di laptop Windows, unduh rclone dari situs resminya `rclone.org/downloads` (pilih *Windows, Intel/AMD 64 bit*), lalu
   ekstrak ZIP-nya ke `C:\rclone`.
2. Di server (langkah 3), pasang rclone dan mulai pengaturan:

   ```bash
   sudo apt install -y rclone
   sudo rclone config
   ```

   Jawab pertanyaannya: `n` (remote baru), nama `gdrive`, jenis penyimpanan ketik `drive`, *client_id* dan
   *client_secret* kosongkan (tekan Enter), *scope* pilih `1`, pertanyaan lain tekan Enter. Saat ditanya
   *Use web browser to automatically authenticate?*, jawab `n`. Layar menampilkan perintah `rclone authorize "drive" "..."`.
3. Di PowerShell laptop, jalankan perintah itu dari folder rclone:

   ```powershell
   cd C:\rclone\rclone-*
   .\rclone.exe authorize "drive" "TEMPEL-KODE-DARI-LAYAR-SERVER"
   ```

   Browser terbuka. Masuk dengan akun Google Anda dan izinkan. PowerShell lalu menampilkan kode panjang. Salin kode
   itu ke server pada pertanyaan *config_token*, lalu jawab `n` (bukan Shared Drive), `y` (simpan), dan `q` (keluar).
4. Hubungkan backup Z-Guard ke Google Drive dan coba sekali:

   ```bash
   echo 'ZGUARD_BACKUP_REMOTE=gdrive:zguard-backup' | sudo tee -a /opt/zguard/backend/.env
   sudo /opt/zguard/deploy/backup.sh
   ```

   Baris terakhir harus berbunyi `Disalin ke gdrive:zguard-backup`. Cek di Google Drive: ada folder `zguard-backup`.

Bila tidak memakai Google Drive, salin manual ke laptop minimal seminggu sekali dari PowerShell:

```powershell
scp -r root@IP_VPS:/var/backups/zguard $HOME\Documents\zguard-backup
```

### 8b. Memulihkan dari backup

Lakukan ini bila server rusak dan Anda memasang ulang di VPS baru, atau sekali sebagai uji coba **sebelum ada data
klien** (pemulihan menimpa semua data yang ada).

1. Pasang Z-Guard seperti langkah 4. Saat skrip selesai, ganti kunci di `/opt/zguard/backend/.env` dengan kunci lama
   dari pengelola password: baris `APP_KEY=` dan `DATA_ENCRYPTION_KEY=`.
2. Taruh dua file backup di `/var/backups/zguard` (dari Google Drive atau laptop), lalu jalankan, dengan
   `TANGGAL` diganti bagian nama file, misalnya `2027-01-15_0625`:

   ```bash
   cd /opt/zguard/backend
   gunzip -c /var/backups/zguard/zguard-db-TANGGAL.sql.gz | sudo docker compose exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD"'
   sudo docker run --rm --volumes-from "$(sudo docker compose ps -q app)" -v /var/backups/zguard:/backup alpine tar xzf /backup/zguard-files-TANGGAL.tgz -C /app/storage
   sudo docker compose up -d --force-recreate
   ```

3. Buka panel pemilik dan web admin, lalu cek: login berhasil, data pegawai terbaca (NIK dan alamat tidak berupa huruf
   acak), dan foto selfie absensi tampil. Bila data terbaca acak, kunci di langkah 1 tidak sama dengan kunci lama.

## Sebelum klien pertama memakai data asli

Server boleh dipasang kapan saja. Sebelum pegawai klien memasukkan data sungguhan, selesaikan daftar ini:

- [ ] **Uji APK di HP Android asli**, minimal dua merek berbeda. Selama pengembangan aplikasi diuji di komputer, jadi
  kamera dan GPS sungguhan belum pernah dicoba. Periksa:
  - absen masuk dan absen pulang di lokasi tugas berhasil, dan selfie tampil di web admin;
  - absen dari luar radius ditolak;
  - absen dengan aplikasi lokasi palsu (*fake GPS*) ditolak;
  - pengajuan izin dengan lampiran foto, lalu disetujui atasan dari HP lain;
  - slip gaji bisa diunduh dan dibuka.
- [ ] **Uji pemulihan backup** sekali (langkah 8b), selagi server masih kosong.
- [ ] **Backup ke luar server** sudah tersambung (langkah 8a).
- [ ] **Kunci enkripsi data** tersimpan di dua tempat terpisah (misalnya pengelola password dan kertas di brankas).
- [ ] **Kebijakan privasi**: isi `ZGUARD_OPERATOR_NAME` dan `ZGUARD_OPERATOR_EMAIL` di `/opt/zguard/backend/.env`
  dengan nama usaha dan email Anda, lalu `cd /opt/zguard/backend && sudo docker compose up -d --force-recreate`. Cek
  `https://zguard.id/kebijakan-privasi`.
- [ ] **Perjanjian layanan** dengan klien ditandatangani. Contohnya ada di
  [`Template_Perjanjian_Layanan.md`](Template_Perjanjian_Layanan.md); minta notaris atau konsultan hukum meninjaunya.
- [ ] **Uji paralel 1–2 minggu**: absensi lama tetap jalan berdampingan dengan Z-Guard, lalu hasilnya dicocokkan
  sebelum penggajian pertama.

Boleh menyusul: notifikasi *push* ke HP (Firebase, lihat `Deploy_VPS.md` bagian FCM) dan email keluar (SMTP).
Tanpa keduanya, notifikasi tetap muncul di dalam aplikasi dan web admin.

## Menjalankan penggajian bulanan

Sekali di awal (login web admin sebagai Superadmin atau Admin Payroll, menu **Penggajian**):

1. **Komponen Gaji**: cek daftar tunjangan/potongan; tambah bila perlu (mis. tunjangan shift).
2. **Gaji per Jabatan**: isi gaji pokok dan tunjangan bawaan tiap jabatan.
3. **Gaji Pegawai**: isi status PTKP (TK/0, K/1, …) dan BPJS tiap pegawai, serta gaji yang berbeda dari jabatannya.
   Cara cepat: *Excel → Export / template Excel*, isi di Excel, lalu *Excel → Import Excel*.
4. **Tarif BPJS & Pajak** dan **Tabel TER PPh 21**: minta akuntan perusahaan mengecek sekali.

Setiap bulan:

1. Pastikan izin, lembur, dan koreksi absensi bulan itu sudah diputuskan.
2. **Periode Gaji → Buat periode** (pilih bulan) → **Hitung gaji**. Buka slip yang bertanda peringatan dan periksa.
   Bila perlu, ubah lewat *Tambah penyesuaian* di slip, lalu hitung ulang.
3. **Ajukan persetujuan**. Admin HR lalu Direktur menyetujui dari menu **Approval** di web admin.
4. Setelah disetujui: **Laporan → Transfer bank** untuk diunggah ke internet banking, lalu **Rilis slip**. Pegawai
   mendapat notifikasi dan bisa membuka slip di aplikasi.
5. Setelah gaji dibayar dan laporan BPJS/PPh 21 diambil, tekan **Kunci periode**.

Bila mulai memakai Z-Guard di tengah tahun, slip Desember akan memberi peringatan karena PPh 21 setahun hanya
dihitung dari bulan yang tercatat di Z-Guard. Cocokkan dengan bagian pajak sebelum dirilis.

## Memulai pembukuan

Buat akun untuk staf keuangan di **Admin & Akun** dengan role **Keuangan** (wajib 2FA seperti akun lain).

Sekali di awal (menu **Keuangan**):

1. **Bagan Akun**: minta akuntan mengecek daftar akun bawaan; tambah akun bank sesuai rekening perusahaan
   (mis. `1102 Bank BCA`). Akun bertanda *sistem* dipakai jurnal otomatis dan tidak bisa dihapus.
2. **Periode Buku → Siapkan 12 periode** untuk tahun berjalan (tahun pertama sudah dibuat otomatis).
3. **Saldo Awal**: isi saldo tiap akun per 1 Januari (dari neraca penutupan tahun lalu). Total debit harus sama dengan
   total kredit, lalu tekan **Posting saldo awal**.
4. Menu **Aset → Daftar Aset**: daftarkan aset yang sudah dimiliki (kosongkan *Dibayar dari* bila nilainya sudah
   masuk saldo awal), lalu **Cetak semua label QR** dan tempel di barangnya. Isi **Anggaran** per divisi bila dipakai.

Setiap bulan:

1. Setelah gaji dirilis, jurnal gaji dibuat otomatis. Di **Keuangan → Pembayaran Gaji**: **Tandai dibayar** setelah
   transfer, **Setor BPJS** dan **Setor PPh 21** setelah disetor, dan **Cairkan kasbon** saat uang kasbon diberikan.
2. Pengajuan pengeluaran yang sudah disetujui: buka lalu **Catat realisasi** (nominal sesuai nota).
3. Pendapatan dan tagihan ke klien: **Jurnal → Buat jurnal manual** (mis. Dr Piutang Usaha / Cr Pendapatan Jasa,
   pilih pusat biaya klien), lalu disetujui Direktur.
4. Tanggal 1 penyusutan bulan lalu berjalan otomatis (atau **Aset → Penyusutan → Jalankan penyusutan**).
5. Cek **Laporan Keuangan** (Neraca Saldo harus seimbang), lalu **Periode Buku → Tutup**.
6. Akhir tahun: setelah Desember ditutup, **Tutup tahun** untuk memindahkan laba/rugi ke laba ditahan.

## Masalah umum

| Masalah | Penyebab & solusi |
| --- | --- |
| Browser: "situs tidak dapat dijangkau" | DNS belum aktif atau salah. Cek dengan `nslookup` (langkah 2). Pastikan kedua record A (`@` dan `*`) mengarah ke `IP_VPS`. |
| Browser: peringatan sertifikat / "koneksi tidak aman" | Sertifikat HTTPS dibuat saat alamat pertama kali dibuka, setelah DNS benar. Tunggu 1 menit lalu muat ulang. Pakai Cloudflare? Pastikan **DNS only** (awan abu-abu). |
| `ssh` menolak password | Periksa password dari penyedia VPS; huruf besar/kecil berpengaruh. Beberapa penyedia memakai user `ubuntu`, bukan `root`. |
| Skrip berhenti dengan "GAGAL" | Baca pesan di atasnya. Jalankan ulang perintah langkah 4; aman diulang. Log lengkap: `sudo tail -n 50 /var/log/zguard-install.log`. |
| "Port 80/443 sudah dipakai" | VPS sudah berisi web server lain. Jalankan `sudo systemctl disable --now apache2 nginx`, lalu ulangi langkah 4. |
| Lupa password panel pemilik | Di server: `cd /opt/zguard/backend && sudo docker compose exec app php artisan zguard:owner-create EMAIL_ANDA` → password baru ditampilkan. |
| Lupa password web admin perusahaan | Minta admin lain mengubahnya di **Admin & Akun**. Tidak ada admin lain? Di server: `cd /opt/zguard/backend && sudo docker compose exec app php artisan zguard:reset-password zeta EMAIL_HR` → password baru ditampilkan. |
| HP hilang / ganti HP, kode 2FA tidak ada | Pakai salah satu **kode pemulihan** di kolom kode saat login. Tidak punya? Di server: `cd /opt/zguard/backend && sudo docker compose exec app php artisan zguard:mfa-reset zeta EMAIL_HR` (panel pemilik: `... zguard:mfa-reset owner EMAIL_ANDA`), lalu login dan pasang 2FA lagi. |
| Login aplikasi: "Terlalu banyak percobaan" | Salah password berulang. Tunggu 1 menit (atau 1 jam bila sudah 20 kali salah), atau reset password pegawai dari web admin. |
| Pegawai lupa password aplikasi | Web admin → **Data Pegawai** → pada baris pegawai pilih **Reset password**. |
| Aplikasi: "tidak dapat terhubung ke server" | Domain saat build APK salah, atau web admin perusahaan belum bisa dibuka di browser. Pastikan `https://zeta.zguard.id/admin` terbuka di HP, lalu build ulang dengan domain yang benar. |
| Build APK gagal (tanda silang merah) | Klik build itu untuk melihat pesannya. Yang paling sering: kode perusahaan salah, atau secret salah salin (ulangi 6b, salin utuh). |
| Server lambat / error setelah ramai | Naikkan paket VPS (RAM 8 GB), lalu `sudo reboot`; Z-Guard menyala sendiri setelah restart. |

Butuh detail teknis (domain sendiri per perusahaan, push notification, perintah lain)? Lihat
[`Deploy_VPS.md`](Deploy_VPS.md).
