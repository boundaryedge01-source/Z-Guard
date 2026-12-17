# Demo Z-Guard untuk Presentasi (gratis, cukup browser)

Demo ini menyalakan Z-Guard lengkap di **GitHub Codespaces**, yaitu komputer gratis milik GitHub yang dibuka lewat browser.
Anda **tidak memasang apa pun** di laptop dan tidak perlu kartu kredit.

Hasilnya **link https** yang bisa dibuka client dari laptop atau HP mana pun. Isinya data contoh lengkap: pegawai,
absensi, pengajuan, gaji, keuangan, dan aset.

> Demo ini untuk presentasi, **bukan untuk dipakai operasional**. Link hanya hidup selama codespace menyala. Untuk
> pemakaian sungguhan, lihat [Demo vs produksi](#demo-vs-produksi-untuk-dijelaskan-ke-client).

---

## 1. Atur dulu agar demo tidak mati di tengah presentasi (sekali saja)

Codespace mati sendiri bila editornya tidak disentuh selama 30 menit. Perpanjang menjadi 4 jam:

1. Buka <https://github.com/settings/codespaces> (login GitHub bila diminta).
2. Cari bagian **Default idle timeout**, ubah angkanya menjadi **240**.
3. Klik **Save**.

## 2. Nyalakan demo (pertama kali 10–15 menit)

1. Buka <https://github.com/boundaryedge01-source/Z-Guard>.
2. Klik tombol hijau **`<> Code`** (kanan atas daftar file).
3. Pilih tab **Codespaces**, lalu klik **Create codespace on main**.
4. Tab baru terbuka. Isinya tampilan editor (mirip Microsoft Word versi programmer). Tunggu sampai bawah layar
   menampilkan jendela hitam (**terminal**) berisi tulisan seperti:

   ```text
   Z-Guard — menyalakan demo (pertama kali 10–15 menit, berikutnya ±1 menit)
   ==> Menunggu Docker
   ==> Menyalakan server
   ```

5. **Biarkan saja**, jangan ditutup. Selesai bila muncul kotak:

   ```text
   ========================== DEMO Z-GUARD SIAP ==========================
   WEB ADMIN PT. Zeta Karya CIGS ...
     Link     : https://....-8080.app.github.dev/admin
   ```

Link, email, dan password juga tersimpan di file **`DEMO-AKUN.txt`**. Klik file itu di daftar file sebelah kiri.

> Terminal tidak terlihat? Klik menu ☰ (kiri atas) → **Terminal** → **New Terminal**, lalu ketik
> `bash deploy/codespaces-demo.sh` dan tekan Enter. Perintah ini aman diulang.

## 3. Buka demonya

1. Dari `DEMO-AKUN.txt` atau terminal, salin **Link web admin**: blok dengan mouse, lalu klik kanan → Copy.
2. Tempel di **tab browser baru**. Login dengan **email** dan **password** di bawah link tersebut.
3. Link yang sama boleh dikirim ke client (WhatsApp/email) supaya mereka mencoba sendiri.

Tampil halaman GitHub "You are about to access a development port..."? Klik **Continue**.

| Link | Untuk |
| --- | --- |
| `https://…-8080.app.github.dev/admin` | Web admin perusahaan: HR, absensi, approval, penggajian, keuangan, aset |
| `https://…-8081.app.github.dev/owner` | Panel pemilik layanan: mengelola perusahaan penyewa, masa sewa, kuota |

## 4. Aplikasi Android untuk demo (opsional, ±15 menit)

1. Salin **alamat server** dari `DEMO-AKUN.txt` (baris `https://…-8080.app.github.dev/api/v1`).
2. Buka <https://github.com/boundaryedge01-source/Z-Guard/actions/workflows/build-apk.yml>.
3. Klik **Run workflow** (kanan), tempel alamat tadi di kolom **api_url**, lalu klik tombol hijau **Run workflow**.
4. Tunggu ±10–15 menit sampai muncul centang hijau. Klik nama build itu, lalu di bagian **Artifacts** klik
   **zeta-apk-…** untuk mengunduh file zip.
5. Ekstrak zip, kirim file `.apk` ke HP (WhatsApp/Drive), buka, dan izinkan **pasang dari sumber tidak dikenal**.
6. Login:
   - pegawai: NIP **A0225**, password **password**;
   - atasan (Danru): NIP **A0100**, password **password**. Akun ini bisa menyetujui pengajuan anggota.

APK ini hanya bisa dipakai selama codespace yang sama menyala. Nama link tetap sama setiap kali codespace dinyalakan
lagi, jadi APK tidak perlu dibuat ulang.

## 5. Alur presentasi yang disarankan (±20 menit)

1. **Panel pemilik**: daftar perusahaan penyewa, masa sewa, kuota. Tunjukkan bahwa ini sistem white label.
2. **Web admin → Dasbor**: kehadiran hari ini, pengajuan menunggu.
3. **Data Pegawai** dan **Absensi**: foto selfie dan lokasi GPS.
4. **Aplikasi HP**:
   - login A0225 → absen, ajukan izin/lembur/pengeluaran, slip gaji, **Aset saya** (konfirmasi terima HT);
   - login A0100 → **Approval** (setujui pengajuan anggota).
5. **Penggajian**: periode bulan lalu sudah dirilis, slip PDF per pegawai, pembayaran gaji.
6. **Keuangan**: jurnal otomatis dari gaji/pengeluaran, laporan neraca saldo, laba rugi, dan neraca (unduh Excel/PDF).
7. **Aset**: daftar aset, label QR, penyusutan, pengajuan CAPEX yang menunggu persetujuan.
8. **Keamanan**: data pribadi dan gaji terenkripsi, log audit berantai, dan login web admin wajib 2FA di produksi
   (di demo dimatikan supaya cepat).

## 6. Setelah presentasi

- **Matikan** agar kuota gratis awet: buka <https://github.com/codespaces>, klik **⋯** di codespace Anda, lalu
  **Stop codespace**.
- **Nyalakan lagi** untuk presentasi berikutnya: halaman yang sama, klik nama codespace. Tunggu ±1–2 menit, link dan
  data tetap sama.
- **Hapus** bila tidak dipakai lagi: **⋯** → **Delete**. Data demo ikut terhapus.

Kuota gratis GitHub kira-kira **60 jam menyala per bulan** (120 core-hour pada mesin 2 core) dan **15 GB**
penyimpanan. Lebih dari cukup untuk beberapa presentasi. Codespace yang tidak dipakai selama 30 hari dihapus otomatis.

## Demo vs produksi (untuk dijelaskan ke client)

| | Demo (sekarang, gratis) | Produksi (dibayar client) |
| --- | --- | --- |
| Server | GitHub Codespaces, hanya menyala saat presentasi | VPS sendiri 2 vCPU / 4 GB, menyala 24 jam (±Rp150–300 rb/bulan) |
| Alamat | `https://nama-acak-8080.app.github.dev` | Domain perusahaan, mis. `https://zeta.zguard.id` (±Rp150–300 rb/tahun) |
| Data | Contoh, boleh diacak-acak | Data asli pegawai, terenkripsi, backup harian otomatis |
| Login web admin | Tanpa 2FA (agar cepat) | Wajib 2FA (aplikasi authenticator) |
| Aplikasi HP | APK uji coba | APK resmi dengan logo dan nama perusahaan; bisa ke Play Store |
| Kecepatan & kapasitas | Cukup untuk demo | Puluhan sampai ratusan pegawai per server |

Pemasangan produksi cukup satu perintah di VPS: lihat [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md).

## Masalah umum

| Gejala | Solusi |
| --- | --- |
| Terminal berhenti dengan tulisan **GAGAL** | Klik di terminal, ketik `bash deploy/codespaces-demo.sh`, lalu Enter. Masih gagal? Kirim screenshot-nya. |
| Link membuka halaman login GitHub / error 401 | Port belum publik. Klik tab **PORTS** di bawah editor → klik kanan baris **8080** → **Port Visibility** → **Public**. Ulangi untuk **8081**. |
| Link tidak bisa dibuka sama sekali | Codespace mati (idle). Buka <https://github.com/codespaces> dan klik codespace Anda untuk menyalakannya lagi. |
| Aplikasi HP: "tidak bisa terhubung ke server" | Pastikan codespace menyala dan port 8080 **Public**. Alamat server di APK harus sama dengan baris di `DEMO-AKUN.txt`. |
| Lupa password demo | Buka file `DEMO-AKUN.txt` di codespace. |
