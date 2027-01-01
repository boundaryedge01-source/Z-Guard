# Keamanan Data ALTERA

Ringkasan teknis perlindungan data di ALTERA: enkripsi data pribadi, password, 2FA, file privat, pembatasan
percobaan, dan log audit. Untuk langkah pemasangan lihat [`Deploy_VPS.md`](Deploy_VPS.md) atau
[`Panduan_Deploy_Pemula.md`](Panduan_Deploy_Pemula.md).

## 1. Kunci enkripsi data (`DATA_ENCRYPTION_KEY`)

- Kunci induk 32 byte (`base64:...`) di `.env`, **terpisah dari `APP_KEY`**. Dibuat otomatis oleh `deploy/install.sh`
  (atau `deploy/update.sh` untuk server lama), atau manual: `php artisan zguard:data-key`.
- Dari kunci induk diturunkan sub-kunci dengan HKDF-SHA256 per **tujuan** (kolom, file, blind index, audit) dan per
  **perusahaan** (`tenant:<kode>`). Database atau file perusahaan A tidak bisa dibuka dengan sub-kunci perusahaan B.
- Salinan kunci ditulis sekali ke `/root/zguard-kunci-data.txt`. **Pindahkan ke password manager lalu hapus file itu.**
  Backup harian sengaja tidak menyertakan `.env`: backup yang dicuri tidak bisa dibaca, tetapi Anda juga tidak bisa
  memulihkannya tanpa kunci ini.

### Rotasi kunci

1. Buat kunci baru: `php artisan zguard:data-key`.
2. Di `.env`: kunci lama dipindah ke `DATA_ENCRYPTION_PREVIOUS_KEYS` (pisahkan koma bila lebih dari satu), kunci baru
   di `DATA_ENCRYPTION_KEY`. Restart container.
3. `php artisan zguard:crypto-rotate` mengenkripsi ulang semua kolom, file, dan blind index setiap perusahaan.
4. Kunci lama boleh dihapus dari `.env` setelah itu, tetapi **simpan arsipnya**: log audit lama ditandatangani dengan
   kunci itu dan hanya bisa diverifikasi selama kuncinya masih ada di `DATA_ENCRYPTION_PREVIOUS_KEYS`.

## 2. Kolom terenkripsi (AES-256-GCM)

| Tabel | Kolom | Blind index (HMAC-SHA256) |
| --- | --- | --- |
| `employees` | NIK, NPWP, no. BPJS Kesehatan & Ketenagakerjaan, tanggal lahir, no. HP, alamat, kontak darurat (nama, hubungan, HP), no. & nama rekening | `nik_hash` (unik), `npwp_hash`, `phone_hash`, `bank_account_no_hash` |
| `users` | token FCM, rahasia 2FA, kode pemulihan 2FA | – |
| `owners` (pusat) | rahasia & kode pemulihan 2FA | – |
| `attendances` | koordinat masuk/pulang, info perangkat | – |
| `attendance_rejections` | koordinat, info perangkat | – |
| `leave_requests`, `overtime_requests`, `resignations`, `attendance_corrections`, `loans` | alasan | – |
| `position_salary_items`, `employee_salary_items` | nominal komponen gaji | – |
| `payslips` | pendapatan, potongan, gaji bersih, bruto pajak, PPh 21, BPJS pegawai & perusahaan, rincian perhitungan (`snapshot`) | – |
| `payslip_items`, `payroll_adjustments` | nominal (dan alasan penyesuaian) | – |
| `payroll_runs` | ringkasan total periode | – |
| `loans`, `loan_installments` | nominal kasbon dan cicilan | – |
| `journals`, `journal_lines` | keterangan, alasan batal & pengajuan jurnal; debit, kredit, memo per baris | – |
| `account_balances`, `opening_balances` | saldo debit/kredit per akun dan saldo awal | – |
| `budgets` | nominal anggaran | – |
| `expenditures` | daftar barang & harga, total, keperluan, nominal realisasi | – |
| `assets`, `asset_depreciations`, `asset_disposals` | nilai perolehan & residu, catatan; nominal penyusutan; hasil pelepasan | – |
| `asset_assignments` | catatan serah terima, info perangkat saat konfirmasi | – |

- Nilai disimpan sebagai payload terenkripsi Laravel (IV acak + tag GCM). Aplikasi membaca dan menulisnya seperti biasa
  lewat cast Eloquent; daftar lengkap ada di `App\Support\Crypto\EncryptedColumns`.
- **Blind index** memungkinkan pencarian persis tanpa mendekripsi: nilai dinormalkan (NIK/NPWP/rekening = angka saja,
  HP `08…` = `628…`) lalu di-HMAC dengan sub-kunci khusus. Dipakai untuk cek NIK ganda dan pencarian NIK/HP di daftar
  pegawai (`Employee::whereBlind('nik', $nik)`).
- Konsekuensi: kolom terenkripsi tidak bisa diurutkan, dicari sebagian (`LIKE`), atau dijumlahkan di SQL.
- Nama, NIP, email, dan nama bank tidak dienkripsi karena dipakai untuk login, pencarian, dan pengurutan.
- Nominal gaji disimpan sebagai rupiah bulat terenkripsi (cast `Encrypted:integer`), jadi total periode dihitung di
  PHP setelah didekripsi, bukan dengan `SUM()` di SQL.

### Hak akses data sensitif

Permission `employees.sensitive` (Superadmin, Admin HR, Admin Payroll). Tanpa permission itu (mis. Supervisor), form
pegawai menyembunyikan identitas, BPJS, rekening, tanggal lahir, dan alamat; export Excel menampilkannya tersamar
(`••••••••••••0001`).

Nominal gaji hanya terlihat oleh pemegang `payroll.view` (Superadmin, Admin Payroll); ubah data gaji butuh
`payroll.manage`. Admin HR dan Direktur yang menjadi penyetuju periode gaji hanya bisa membuka halaman periode yang
sedang/pernah mereka proses (tanpa menu Penggajian). Pegawai hanya melihat slip miliknya sendiri setelah periode
dirilis. Melihat slip di aplikasi (`payslip.viewed`) dan mengunduh PDF (`payslip.pdf`) tercatat di log audit.

Role **Keuangan** (`finance.view` / `finance.manage`, `assets.*`) melihat buku besar, laporan keuangan, dan total gaji
per pusat biaya lewat jurnal, tetapi **tidak** mendapat `payroll.view` (rincian slip per pegawai) maupun
`requests.view` (alasan izin/sakit). Direktur yang menyetujui jurnal manual hanya bisa membuka jurnal yang sedang/pernah
ia proses. Pembuat jurnal manual tidak bisa menyetujui jurnalnya sendiri (termasuk Superadmin). Aplikasi pegawai tidak
pernah menerima nilai rupiah aset. Posting jurnal (`journal.posted`), pembatalan, tutup periode, realisasi pengeluaran,
dan serah terima aset tercatat di log audit.

## 3. File privat terenkripsi

- Selfie absen, foto pegawai, dan lampiran pengajuan dienkripsi AES-256-GCM sebelum ditulis ke disk.
  Format file: `ZGE1` + nonce 12 byte + tag 16 byte + ciphertext.
- Tidak ada URL publik. Aplikasi pegawai mengambil file lewat API yang memeriksa pemiliknya; web admin memakai
  tautan bertanda tangan (`/admin/files/...`) yang berlaku 10 menit dan hanya untuk akun yang membuatnya.
  Lampiran dan cetak formulir lewat controller yang memeriksa hak lihat pengajuan.
- File lama (sebelum fitur ini) dienkripsi oleh migrasi `encrypt_private_files` saat pembaruan.

## 4. Password dan 2FA

- Password di-hash **Argon2id** (memori 64 MB, 4 iterasi). Hash bcrypt lama tetap diterima dan langsung diganti
  Argon2id saat pengguna berhasil login.
- **2FA wajib** untuk semua akun web admin dan panel pemilik (`REQUIRE_MFA=true`): aplikasi authenticator (TOTP) dan
  8 kode pemulihan. Login pertama setelah pembaruan langsung diarahkan ke halaman pemasangan 2FA.
- HP hilang dan kode pemulihan tidak ada:
  `php artisan zguard:mfa-reset <kode-perusahaan> <email>` (atau `owner <email>` untuk panel pemilik).
- **Aplikasi pegawai**: 2FA wajib untuk atasan (punya anak buah, atau punya peran panel: superadmin, admin HR,
  admin payroll, supervisor, finance) dan pilihan untuk satpam. Atasan yang belum memasang hanya bisa membuka
  halaman Pasang 2FA; API lain dibalas 403 `mfa_setup_required`. Rahasia 2FA sama dengan web, jadi kode dari
  Google Authenticator berlaku di keduanya.
- Kode 2FA di aplikasi diminta lewat tantangan sekali pakai yang berlaku 5 menit. Lima kode salah mengakhiri
  tantangan, dan kode yang sudah dipakai tidak bisa dipakai ulang. Kode pemulihan juga diterima, masing-masing sekali.
- Admin bisa **Reset 2FA** dan **Lepas akun Google** pegawai dari menu Admin & Akun (web admin). Reset 2FA juga mencabut
  semua token login aplikasi pegawai itu.

## 4a. Login dengan Google

- Tersedia di web admin, panel pemilik, dan aplikasi HP setelah secret `GOOGLE_OAUTH_CLIENT_ID` dan
  `GOOGLE_OAUTH_CLIENT_SECRET` diisi (lihat [Panduan_Login_Google.md](Panduan_Login_Google.md)).
  Tanpa secret itu tombolnya tidak tampil.
- Login Google **tidak melewati 2FA**: akun yang memakai 2FA tetap diminta kode setelah memilih akun Google.
- Akun dikenali dari ID Google (`sub`). Akun web dengan email yang sama dan sudah diverifikasi Google tersambung
  otomatis saat pertama kali masuk. Akun pegawai HP (login NIP) harus menyambungkan akun Google sendiri dari Profil.
- Server memeriksa `state` acak sekali pakai (10 menit, terikat ke perusahaan), lalu `iss`, `aud`, `exp`, dan
  `email_verified` pada `id_token` dari Google. Email Google disimpan terenkripsi, hanya untuk ditampilkan.
- Aplikasi HP membuka browser, dan server mengembalikan kode sekali pakai (2 menit) ke aplikasi. Kode itu hanya
  bisa ditukar dengan pasangan PKCE milik aplikasi yang memulai login, jadi aplikasi lain yang mencegatnya tidak
  bisa memakainya.
- Semua kejadian masuk audit log: `auth.google_login`, `auth.google_linked`, `auth.google_unlinked`,
  `api.mfa_challenge_failed`.

## 5. Pembatasan percobaan (rate limit)

| Endpoint | Batas |
| --- | --- |
| Login aplikasi | 5/menit per NIP+IP, 20/jam per NIP dari IP mana pun, 60/menit per IP |
| Semua API yang butuh login | 120/menit per akun |
| Absen masuk/pulang | 10/menit per akun |
| Buat/ubah pengajuan, setujui/tolak | 20/menit per akun |
| Unggah foto profil | 10/menit per akun |
| Unduh slip gaji PDF (web & aplikasi) | 30/menit per akun |
| Login web admin & panel pemilik | 5/menit (bawaan Filament) |

Waktu respons login aplikasi sama untuk NIP terdaftar dan tidak terdaftar (hash tetap dihitung).

## 6. Log audit anti-ubah

- Tabel `audit_logs` di setiap database perusahaan dan `owner_audit_logs` di database pusat. Hanya bisa ditambah;
  model menolak ubah/hapus.
- Setiap baris: waktu, kejadian, kanal (web/api/console), pelaku, objek, rincian **tanpa data pribadi mentah**,
  HMAC alamat IP, `prev_hash`, dan `hash = HMAC-SHA256(kunci audit, prev_hash | SHA-256(JSON kanonik baris))`.
  Karena memakai kunci, orang yang hanya punya akses database tidak bisa menyusun ulang rantai.
- Kejadian yang dicatat: login/logout/gagal login (panel & aplikasi; email/NIP disimpan sebagai HMAC), pasang/
  reset 2FA, buat/ubah/hapus pegawai, akun, role, master data, alur approval, saldo cuti, pengaturan, perusahaan
  penyewa (hanya nama kolom yang berubah), pengajuan dibuat/disetujui/ditolak/dibatalkan (termasuk override
  Superadmin), export Excel (jenis dan jumlah baris), import pegawai & gaji, cetak formulir, hitung/ajukan/rilis/kunci periode gaji, penyesuaian slip (hanya nama kolom), buka/unduh slip gaji, buka lampiran, reset password
  dan 2FA dari server, rotasi kunci.
- **Verifikasi**: tombol *Verifikasi rantai* di Pengaturan → Log Audit (hanya Superadmin) dan di panel pemilik, serta
  `php artisan zguard:audit-verify` yang dijadwalkan setiap hari pukul 01:30. Hash baris terakhir yang lolos disimpan
  sebagai jangkar di database pusat (`audit_anchors`), sehingga baris diubah, dihapus di tengah, maupun baris
  terbaru yang dihapus semuanya terdeteksi. Hasil rusak dicatat sebagai log kritis.
