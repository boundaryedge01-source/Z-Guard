# Panduan Pasang Z-Guard Gratis di Laptop (Rp0, tanpa kartu)

Panduan ini untuk Anda yang **belum punya modal**: tanpa VPS sewaan, tanpa beli domain, dan tanpa kartu kredit/debit.
Semua langkah cukup salin-tempel. Waktu total sekitar 2–3 jam, sebagian besar menunggu.

| Bagian | Diganti dengan | Biaya |
| --- | --- | --- |
| VPS (server) | **Laptop/PC Windows Anda sendiri**, menjalankan Ubuntu di dalam Windows (WSL) | Rp0 |
| Domain | **Domain gratis DigitalPlat**, mis. `zetaguard.dpdns.org` | Rp0 |
| Alamat internet + HTTPS | **Cloudflare Tunnel** (paket Free) | Rp0 |

Hasil akhirnya sama dengan versi VPS:

| Yang didapat | Alamat (contoh, domain `zetaguard.dpdns.org`) |
| --- | --- |
| Panel pemilik | `https://zetaguard.dpdns.org/owner` |
| Web admin PT. Zeta Karya CIGS | `https://zeta.zetaguard.dpdns.org/admin` |
| Aplikasi Android pegawai | file APK, server `https://zeta.zetaguard.dpdns.org/api/v1` |

> **Yang perlu diketahui sebelum mulai**
>
> - **Laptop = server.** Selama laptop mati, tertidur (sleep), atau internet putus, web admin dan aplikasi pegawai
>   tidak bisa dipakai. Biarkan laptop menyala dan tersambung charger.
> - Kecepatan bergantung pada internet rumah (terutama kecepatan *upload*). Cukup untuk uji coba dan puluhan pegawai.
> - Data tersimpan di laptop. **Backup rutin** (bagian G) sangat penting.
> - Nanti, saat sudah ada dana, pindah ke VPS cukup dengan backup + [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md).

Di seluruh panduan, ganti `zetaguard.dpdns.org` dengan domain Anda.

---

## A. Siapkan laptop

### A1. Syarat laptop

- Windows 10 (versi 22H2) atau Windows 11.
- RAM minimal **8 GB** dan ruang kosong disk minimal **30 GB**.
- Internet yang stabil (WiFi rumah atau kabel).

### A2. Pasang Ubuntu (WSL)

1. Klik **Start**, ketik **PowerShell**, klik kanan **Windows PowerShell** → **Run as administrator** → **Yes**.
2. Ketik perintah ini, lalu Enter:

   ```powershell
   wsl --install -d Ubuntu-24.04
   ```

3. Tunggu sampai selesai, lalu **restart laptop** bila diminta.
4. Setelah restart, jendela **Ubuntu** terbuka sendiri. Bila tidak terbuka, klik Start dan ketik **Ubuntu 24.04**.
   Ubuntu meminta:
   - **username**: huruf kecil tanpa spasi, mis. `zguard`;
   - **password**: dua kali. Saat mengetik password tidak ada tanda yang muncul; itu normal.

   Catat password ini. Password ini dipakai setiap kali menjalankan perintah `sudo`.
5. Berhasil bila tampil baris seperti `zguard@NAMA-LAPTOP:~$`.

Mulai sekarang, "jendela Ubuntu" adalah jendela ini. Untuk menempel (paste), **klik kanan** di jendela.

> Muncul error `0x80370102` atau "Virtual Machine Platform"? Fitur virtualisasi di BIOS belum aktif. Lihat
> [Masalah umum](#h-masalah-umum).

### A3. Laptop jangan tidur

Buka **PowerShell** biasa (tidak perlu administrator), lalu jalankan satu per satu:

```powershell
powercfg /change standby-timeout-ac 0
```

```powershell
powercfg /change hibernate-timeout-ac 0
```

```powershell
powercfg /setacvalueindex SCHEME_CURRENT SUB_BUTTONS LIDACTION 0
```

```powershell
powercfg /setactive SCHEME_CURRENT
```

Artinya: saat tersambung charger, laptop tidak pernah tidur, dan **menutup layar tidak mematikan laptop**. Layar
boleh mati sendiri; itu tidak mengganggu.

## B. Ambil domain gratis (DigitalPlat)

1. Buka <https://dash.domain.digitalplat.org/> → **Register** (daftar akun).
2. Isi data **asli**: email aktif, nama, nomor HP, dan alamat. Data palsu bisa membuat domain ditolak atau diblokir.
3. Buka email Anda dan klik tautan verifikasi bila diminta, lalu login ke dashboard.
4. **Jangan daftarkan domain dulu.** Siapkan Cloudflare (bagian C) agar Anda punya *nameserver* yang diminta formulir
   pendaftaran domain.

Satu akun DigitalPlat mendapat **1 domain gratis**. Pilih nama yang mudah, mis. `zetaguard` → `zetaguard.dpdns.org`.
Domain gratis ini perlu **diperpanjang (gratis)** dari dashboard DigitalPlat; ikuti pengingat yang tampil di sana.

## C. Cloudflare (DNS dan HTTPS gratis)

1. Buka <https://dash.cloudflare.com/sign-up>, daftar dengan email dan password, lalu verifikasi email.
2. Di dashboard Cloudflare klik **Add a domain** (atau **Onboard a domain**), lalu:
   - ketik domain lengkap yang Anda inginkan, mis. `zetaguard.dpdns.org`;
   - pilih **Quick scan for DNS records** (bawaan), lalu **Continue**;
   - pilih paket **Free** ($0), lalu **Continue**. Tidak perlu kartu.
3. Cloudflare menampilkan **dua nameserver**, mis. `ada.ns.cloudflare.com` dan `bob.ns.cloudflare.com`. Salin keduanya
   persis.
4. Kembali ke **DigitalPlat** → **Register** domain:
   - isi nama (`zetaguard`), pilih akhiran **.dpdns.org**, lalu **Check availability**;
   - isi kolom nameserver dengan **dua nameserver Cloudflare** dari langkah 3;
   - centang persetujuan kebijakan, lalu kirim.
5. Kembali ke Cloudflare, klik **Check nameservers now**.
6. Tunggu sampai status domain di Cloudflare menjadi **Active**. Cloudflare juga mengirim email. Biasanya 10 menit
   sampai beberapa jam, paling lama 24 jam.

> Cloudflare menolak domain di langkah 2 karena belum terdaftar? Balik urutannya: daftarkan dulu domainnya di
> DigitalPlat (bagian B), tunggu terdaftar, lalu tambahkan ke Cloudflare, dan isi nameserver Cloudflare di menu
> pengelolaan domain DigitalPlat.

**Tidak perlu membuat record DNS apa pun** di Cloudflare. Skrip pemasangan membuatnya otomatis.

## D. Pasang Z-Guard (satu perintah)

Pastikan domain sudah **Active** di Cloudflare. Di **jendela Ubuntu**, tempel perintah ini, lalu Enter:

```bash
curl -fsSL https://raw.githubusercontent.com/boundaryedge01-source/Z-Guard/main/deploy/install.sh | sudo bash
```

Masukkan password Ubuntu (dari A2) bila diminta. Skrip mendeteksi WSL dan otomatis memakai **mode Cloudflare
Tunnel**. Pertanyaan yang muncul:

| Pertanyaan | Contoh jawaban |
| --- | --- |
| Domain utama | `zetaguard.dpdns.org` |
| Email Anda | email aktif Anda |
| Nama Anda | nama Anda |
| Email login panel pemilik | Enter (sama dengan email di atas) |
| Kode perusahaan pertama | Enter → `zeta` (alamatnya jadi `zeta.zetaguard.dpdns.org`) |
| Nama perusahaan pertama | Enter → `PT. Zeta Karya CIGS` |
| Email login HR/superadmin perusahaan | email HR, atau Enter |

Dua hal yang mungkin terjadi di tengah jalan:

- **"Systemd di WSL belum aktif"**: skrip sudah mengaktifkannya. Tutup jendela Ubuntu, buka PowerShell, ketik
  `wsl --shutdown`, buka Ubuntu lagi, lalu jalankan perintah pemasangan yang sama.
- **LOGIN CLOUDFLARE**: muncul alamat panjang `https://dash.cloudflare.com/argotunnel?...`.
  1. Blok alamat itu dengan mouse, lalu klik kanan untuk menyalin.
  2. Tempel di browser (Chrome/Edge), login ke Cloudflare bila diminta.
  3. Klik domain Anda, lalu **Authorize**.
  4. Kembali ke jendela Ubuntu; pemasangan berlanjut sendiri.

Lalu tunggu **10–20 menit**. Di akhir tampil **alamat, email, dan password** untuk panel pemilik dan web admin.
Simpan baik-baik. Lihat lagi kapan saja dengan:

```bash
sudo cat /root/zguard-akun.txt
```

Salin juga **kunci enkripsi data** ke tempat aman, lalu hapus filenya dari laptop:

```bash
sudo cat /root/zguard-kunci-data.txt
```

```bash
sudo shred -u /root/zguard-kunci-data.txt
```

> Kunci ini **wajib disimpan** (mis. di catatan HP atau pengelola password). Tanpa kunci yang sama, backup tidak bisa
> dibuka.

Perintah pemasangan boleh dijalankan ulang kapan saja; data dan password yang sudah ada tidak ditimpa.

## E. Coba buka

Buka dari laptop atau HP mana pun:

1. `https://zetaguard.dpdns.org/owner` → login akun **panel pemilik** → pasang **2FA** dengan aplikasi authenticator di
   HP (Google Authenticator / Microsoft Authenticator).
2. `https://zeta.zetaguard.dpdns.org/admin` → login akun **web admin** → pasang 2FA.

Langkah berikutnya sama dengan [Panduan Deploy Pemula, langkah 5](Panduan_Deploy_Pemula.md#langkah-5-coba-buka)
(ganti password, isi master data dan pegawai).

## F. Aplikasi Android (APK)

Ikuti [Panduan Deploy Pemula, langkah 6](Panduan_Deploy_Pemula.md#langkah-6-membuat-aplikasi-android-apk), dengan dua
penyesuaian:

- Perintah membuat kunci APK dijalankan di **jendela Ubuntu**:

  ```bash
  sudo /opt/zguard/deploy/android-key.sh
  ```

- Saat **Run workflow** di GitHub, isi **domain** dengan domain gratis Anda, mis. `zetaguard.dpdns.org`. Aplikasi
  otomatis terhubung ke `https://zeta.zetaguard.dpdns.org/api/v1`.

## G. Supaya tetap jalan setiap hari

### G1. Nyalakan server otomatis setelah laptop restart

Ubuntu di WSL berhenti bila tidak ada jendela yang memakainya. Tugas ini menjaganya tetap hidup sejak Anda login ke
Windows. Buka **PowerShell sebagai administrator** (klik kanan → Run as administrator), lalu tempel **sekaligus**
empat baris ini:

```powershell
$aksi = New-ScheduledTaskAction -Execute "powershell.exe" -Argument '-WindowStyle Hidden -Command "wsl.exe -d Ubuntu-24.04 -u root -e sleep infinity"'
$pemicu = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$atur = New-ScheduledTaskSettingsSet -ExecutionTimeLimit 0 -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName "Z-Guard server" -Action $aksi -Trigger $pemicu -Settings $atur
```

Mulai sekarang, setiap kali laptop menyala dan Anda **login ke Windows**, server Z-Guard ikut menyala sendiri (tunggu
1–2 menit). Anda boleh menutup jendela Ubuntu.

Setelah Windows Update me-restart laptop, cukup login ke Windows lagi.

### G2. Backup

Backup harian otomatis tersimpan di Ubuntu (`/var/backups/zguard`, 7 hari terakhir). Karena laptop bisa rusak atau
hilang, **salin backup keluar laptop** minimal seminggu sekali:

```bash
mkdir -p /mnt/c/zguard-backup && sudo cp /var/backups/zguard/* /mnt/c/zguard-backup/
```

Lalu unggah isi folder `C:\zguard-backup` ke Google Drive. Simpan kunci enkripsi data (bagian D) **terpisah** dari
backup.

### G3. Memperbarui Z-Guard

Di jendela Ubuntu:

```bash
sudo /opt/zguard/deploy/update.sh
```

### G4. Pindah ke VPS nanti

1. Pasang VPS dan domain dengan [Panduan Deploy Pemula](Panduan_Deploy_Pemula.md).
2. Pindahkan backup terakhir beserta kunci enkripsi data yang sama.

Bila ingin memakai domain DigitalPlat yang sama di VPS, hapus dulu tunnel `zguard` dan record DNS-nya di Cloudflare.

## H. Masalah umum

| Gejala | Penyebab dan solusi |
| --- | --- |
| `0x80370102` / "enable Virtual Machine Platform" saat `wsl --install` | Virtualisasi mati di BIOS. Restart, masuk BIOS (biasanya tekan F2/F10/Del saat logo muncul), aktifkan **Intel VT-x / AMD-V / SVM**, simpan, lalu ulangi A2. |
| Cloudflare: **Error 1033** | Laptop mati, tidur, internet putus, atau server belum menyala. Pastikan laptop menyala dan login Windows, tunggu 2 menit. |
| Cloudflare: **Error 502** | Server sedang menyala/memperbarui. Tunggu 1–2 menit lalu muat ulang. |
| Domain di Cloudflare tidak kunjung **Active** | Nameserver di DigitalPlat belum benar. Cocokkan persis dengan dua nameserver dari Cloudflare, lalu tunggu (maks. 24 jam). |
| Saat pemasangan: "Gagal mengatur DNS" | Domain belum Active, atau saat login Cloudflare Anda memilih domain lain. Jalankan perintah pemasangan lagi. |
| Login Cloudflare kedaluwarsa | Jalankan perintah pemasangan yang sama lagi; alamat login baru akan muncul. |
| Cek kondisi server | Di jendela Ubuntu: `cd /opt/zguard/backend && sudo docker compose ps` (semua harus *running*) dan `sudo docker compose logs --tail 20 cloudflared`. |
| Lupa password web admin | Lihat [Panduan Deploy Pemula, Masalah umum](Panduan_Deploy_Pemula.md#masalah-umum); perintahnya sama, dijalankan di jendela Ubuntu. |
| Laptop terasa berat | Ubuntu memakai maks. setengah RAM. Tutup aplikasi lain, atau batasi lewat file `.wslconfig` (`[wsl2]` → `memory=4GB`). |
