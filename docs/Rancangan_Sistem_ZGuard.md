# Rancangan Sistem Z-Guard — Workforce & Remote Monitoring System

**Versi:** 0.1 (draft untuk review) · **Tanggal:** 9 Desember 2026
**Klien:** Z-Guard / PT. Zeta Karya CIGS
**Platform:** Web Admin (Laravel) + Aplikasi Mobile Karyawan (Flutter, Android & iOS)
**Sumber referensi:** Buku Panduan Aplikasi Z-Guard (14 hal.) dan Presentasi Aplikasi Z-Guard (29 slide)

---

## Daftar Isi
1. Ringkasan & Tujuan
2. Aktor & Hak Akses
3. Modul & Fitur
4. Alur Bisnis
5. Desain Database
6. Arsitektur Teknis
7. Keamanan & Aturan Bisnis
8. Kebutuhan Non-Fungsional
9. Roadmap Pengerjaan
10. Pertanyaan Terbuka untuk Z-Guard

---

## 1. Ringkasan & Tujuan

Z-Guard adalah aplikasi manajemen SDM untuk **Badan Usaha Jasa Pengamanan (BUJP) dan outsourcing SDM**.
Admin mengelola karyawan, absensi, patroli, aktivitas, approval, dan penggajian dari web. Karyawan di
lapangan melakukan absensi, patroli, dan pelaporan dari HP. Semuanya tercatat **realtime**.

### Masalah yang diselesaikan

| Cara lama | Masalah | Solusi Z-Guard |
|---|---|---|
| Absen mesin finger / kertas | Titip absen, mesin rusak, biaya kumpul data, sulit dikontrol | Absen **selfie + GPS radius** dari HP, realtime |
| Patroli dengan buku/ceklis manual | Waktu & lokasi rawan dicurangi, tidak bisa dipantau langsung | **Scan QR checkpoint** + foto + koordinat + catatan |
| Laporan lewat grup chat | Chat terhapus, sulit dicari, copy-paste, anggota grup terbatas | Data tersimpan rapi di database, laporan otomatis, tanpa batas anggota |
| Pengajuan izin/lembur/resign di kertas | Lambat, mudah hilang | Pengajuan dari HP, approval berjenjang, status bisa dilacak |
| Slip gaji cetak | Biaya & distribusi | Slip gaji digital di aplikasi setiap bulan |

### Tujuan versi pertama
Membangun ulang seluruh fitur Z-Guard yang ada di dokumen referensi (web + mobile), dengan fondasi yang
siap dikembangkan menjadi sistem **all-in-one** (keuangan, invoice klien, aset, CRM) di fase berikutnya.

---

## 2. Aktor & Hak Akses

| Role | Platform | Keterangan |
|---|---|---|
| **Superadmin** | Web | Akses penuh, kelola admin, pengaturan web |
| **Admin HR** | Web | Master data, data pegawai, jadwal, laporan, approval |
| **Admin Payroll** | Web | Data penggajian, import gaji, rilis slip, data lembur |
| **Supervisor / Atasan** (Danru, Koordinator, Manager) | Web + Mobile | Approver izin/lembur/resign untuk bawahannya; terima SOS; kirim atensi |
| **Pegawai** — HO, Operasional, Security, Cabang (mis. Banda Aceh) | Mobile | Absen, patroli, aktivitas, pengajuan, lihat slip gaji |
| **Klien** (opsional, fase lanjut) | Web | Hanya melihat laporan patroli/aktivitas di areanya |

### Matriks akses (ringkas)

| Modul | Superadmin | Admin HR | Admin Payroll | Supervisor | Pegawai |
|---|:-:|:-:|:-:|:-:|:-:|
| Dashboard | ✔ | ✔ | ✔ | ✔ (timnya) | – |
| Master Data | ✔ | ✔ | lihat | – | – |
| Data Pegawai | ✔ | ✔ | lihat | lihat (timnya) | profil sendiri |
| Jadwal / Schedule | ✔ | ✔ | – | ✔ (timnya) | lihat sendiri |
| Absensi | ✔ | ✔ | lihat | lihat (timnya) | milik sendiri |
| Patroli / Ceklis / Aktivitas | ✔ | ✔ | – | ✔ (timnya) | input & lihat sendiri |
| Approval | ✔ | ✔ | lembur | ✔ (timnya) | ajukan |
| Penggajian | ✔ | lihat | ✔ | – | slip sendiri |
| Laporan & Export | ✔ | ✔ | ✔ (gaji) | ✔ (timnya) | cetak history sendiri |
| Pengaturan Web & Admin | ✔ | – | – | – | – |

Hak akses diatur berbasis **role + permission** (bisa dikustom per admin), dengan **scope data** per
divisi / klien / area / cabang.

---

## 3. Modul & Fitur

### 3.1 Aplikasi Mobile (Karyawan)

#### a. Login & Profil
- Login dengan **NIP + password**.
- Menu samping: Home, Absen, Izin, Patroli, Aktivitas, History, Slip Gaji, Profil, Keluar.
- Profil: foto (ganti via kamera/galeri), NIP, Nama, Jabatan, DOJ (tanggal masuk), Due Date (akhir kontrak),
  Departemen, Lokasi Penempatan.
- Ganti password dari halaman profil.

#### b. Beranda
- Greeting sesuai waktu (Selamat Pagi/Siang/Sore/Malam) + nama panggilan.
- Jam kerja / shift aktif (tampil setelah absen masuk).
- Shortcut menu: Izin, Patroli, Aktivitas, History, Slip Gaji.
- Tombol **Absen Masuk** dan **Absen Pulang** (pulang aktif hanya setelah absen masuk).
- Rekap bulan berjalan (filter bulan & tahun): **Hadir, Izin, Sakit, Terlambat**.
- Ringkasan 1 minggu terakhir.
- Navigasi bawah: Home, Lembur, **WhatsApp ke atasan** (tombol tengah), Resign, Profil.

#### c. Absen Masuk & Pulang (selfie)
1. Tekan Absen Masuk / Pulang.
2. Aplikasi ambil GPS → cek **dalam radius area penugasan**. Di luar radius → ditolak.
3. Pilih shift (mis. Office Hour 08:00–17:30, CMO Pagi, CMO Malam 20:00–08:00, Ops. ATM, Ops. CIT).
   Default: shift dari jadwal hari itu.
4. Ambil selfie dengan **kamera depan** (tidak boleh dari galeri).
5. Simpan → jam masuk tampil di kartu Absen Masuk; status terlambat dihitung otomatis.
- Mendukung shift lintas hari (mis. malam 20:00–08:00).

#### d. History Absensi
- Filter tanggal awal–akhir; Tampilkan, Cetak (PDF), Clear.
- Tabel: tanggal, shift, jam masuk, jam pulang.
- Klik jam → lihat **foto selfie** absen.
- Edit → pilih jenis kehadiran (Hadir/Izin/Sakit/…) + keterangan (perubahan tercatat & bisa perlu approval).

#### e. Pengajuan Izin / Cuti / Sakit
- Form: Nama (otomatis), tanggal mulai & selesai, jenis izin (Cuti Tahunan, Cuti Melahirkan, Sakit, …),
  upload lampiran (JPG/PNG/GIF), keterangan.
- Daftar pengajuan dengan status **Pending → Approved / Rejected**; bisa edit/hapus selama Pending; cetak formulir.

#### f. Patroli dengan Scan QR
- Daftar patroli (filter tanggal) + tombol Tambah.
- Halaman scan: tampil tanggal, jam, nama, **lat-long**; arahkan kamera ke QR checkpoint.
- Setelah scan valid → Detail Patroli: kode aset/checkpoint (otomatis), status **Aman / Tidak Aman**,
  keterangan, upload foto → Simpan.
- Tabel hasil: tanggal-jam, nama checkpoint (mis. "Gerbang Utama"), status, keterangan.

#### g. Ceklis (QR Ceklis)
- Sama seperti patroli, tapi untuk pengecekan item/aset (mis. APAR, panel listrik, genset) dengan daftar
  pertanyaan ceklis per titik. *(Ada di dashboard & master data referensi; detail form perlu dikonfirmasi.)*

#### h. Aktivitas
- Form: lat-long otomatis, nama, perimeter/lokasi kegiatan, upload foto/dokumen (JPG/JPEG/DOC/PDF), keterangan.
- Pop-up "Berhasil" lalu muncul di daftar aktivitas.
- Bisa dipakai staf, operasional, maupun security.

#### i. Pengajuan Lembur
- Form: tanggal lembur, jam mulai, jam selesai, jenis lembur (mis. Back Up, On Call), lampiran, keterangan.
- Status Pending → Approved/Rejected; cetak Surat Perintah Kerja Lembur.

#### j. Pengajuan Resign
- Form: tanggal resign, alasan (pilihan), keterangan, lampiran surat.
- **Validasi: tanggal resign minimal 30 hari dari tanggal pengajuan.**
- Tampil: klien, area, tanggal pengajuan, status.

#### k. Slip Gaji
- Daftar per periode: gaji pokok, total penerimaan, total potongan, take home pay.
- Detail: rekening bank (bank, no rekening, nama pemilik), rincian penerimaan (gaji pokok, uang makan,
  tunjangan jabatan, komunikasi, transportasi, lembur, …), rincian potongan (BPJS Kesehatan, BPJS TK,
  potongan terlambat, potongan tidak hadir, …). Bisa unduh PDF.

#### l. Koordinasi, SOS & Atensi
- Tombol WhatsApp membuka chat ke nomor atasan langsung.
- **SOS**: tombol darurat → kirim lokasi + waktu ke atasan & command center (push notif + bunyi alarm).
- **Atensi**: perintah/pengumuman dari atasan/admin ke pegawai (per area/divisi/individu) via push notif;
  pegawai menandai "sudah dibaca".

### 3.2 Web Admin

#### a. Header & Navigasi
- Tanggal hari ini, badge notifikasi per jenis (pengajuan izin, lembur, cuti, patroli, ceklis, resign, dll),
  menu user (profil, ganti password, keluar).
- Menu kiri: Beranda, Master Data, Data Pegawai, Data HR, Data Penggajian, Laporan, Approval, Export,
  Pengaturan Web, Admin, Keluar.

#### b. Beranda / Dashboard
- Kartu jumlah pegawai per divisi: **HO, Operasional, Security, Cabang (BNA)**.
- Kartu hari ini: jumlah absensi, patroli, ceklis, aktivitas, izin, lembur, cuti, resign.
- Grafik statistik kehadiran 30 hari terakhir.
- Tabel **Absensi Hari Ini**: nama, jabatan, klien-area, jam masuk, jam pulang, status, aksi.

#### c. Master Data
| Menu | Isi utama |
|---|---|
| Data Klien | nama klien, alamat, kontak, PIC, kontrak |
| Data Area | nama area, alamat, **koordinat + radius (meter)**, klien, jumlah karyawan |
| Data QR Patroli | checkpoint per area, kode, generate & cetak QR |
| Data QR Ceklis | titik ceklis per area, item pertanyaan, generate & cetak QR |
| Data Jabatan | Anggota, Danru, Koordinator, Ass. Manager, Branch Manager, HRD, Direktur, Custody ATM, … |
| Data Cabang | cabang (Head Office, Palembang, Banda Aceh, …) |
| Data Departemen | Security Services, Operasional, HO, … |
| Data Shift | nama shift, jam masuk, jam pulang, toleransi telat, lintas hari |
| Libur Nasional | tanggal & nama hari libur |

Semua menu: tabel (show entries, search, sort, pagination), Tambah Baru, Edit, Hapus.

#### d. Data Pegawai
- Sub-menu per divisi: Head Office, Operasional, Security Services, Banda Aceh (cabang).
- Kolom: NIP, nama, jabatan, durasi kontrak (mulai–akhir), klien-area, status (**Kontrak/Tetap**), lampiran.
- Aksi: cetak, edit, hapus; **Import Excel**; Tambah Baru.
- Detail: data pribadi, kontak, rekening bank, atasan langsung, area penugasan, dokumen (KTP, KTA satpam, kontrak).
- Pengingat kontrak akan berakhir.

#### e. Data HR
- Jadwal / **Schedule** shift pegawai (per area, bulanan; input massal / import).
- Rekap kehadiran, data izin, cuti, resign, riwayat kontrak.
- Saldo cuti tahunan.

#### f. Data Penggajian
- Sub-menu: Data Gaji HO, Data Gaji Ops, Data Gaji SS (Security Services), Data Gaji BNA, Data Lembur.
- Kolom: NIP, nama, klien & area, total penerimaan, total potongan, penerimaan bersih, periode.
- **Import gaji dari Excel** per periode; cetak/edit/hapus slip; rilis slip ke mobile.
- Data lembur yang sudah approved menjadi input komponen lembur.

#### g. Laporan
| Laporan | Isi |
|---|---|
| Laporan Absensi | per pegawai per bulan: tanggal, jam masuk, terlambat, jam pulang, pulang cepat, durasi, lembur, status; baris merah untuk terlambat/alpa; Ekspor Semua |
| Laporan Schedule | jadwal shift vs realisasi |
| Laporan Patroli | per periode: tanggal, jam, QR, checkpoint, foto, status, keterangan |
| Laporan Aktivitas | per periode: tanggal, jam, lokasi, foto, catatan |
| Formulir Izin & Lembur | cetak ber-kop perusahaan (nomor dokumen, revisi, lokasi simpan ISO), tanda tangan pengaju & penyetuju |

Format ekspor: **PDF dan Excel**.

#### h. Approval
- Satu inbox untuk Izin, Cuti, Sakit, Lembur, Resign, koreksi absensi.
- Lihat lampiran, setujui/tolak dengan catatan; notifikasi ke pegawai.
- Opsional approval bertingkat (Supervisor → HRD).

#### i. Export, Pengaturan Web, Admin
- Export data massal (pegawai, absensi, patroli, gaji).
- Pengaturan: nama & logo perusahaan, kop surat, aturan absen (toleransi telat, wajib selfie, radius default),
  nomor WhatsApp, kunci Firebase.
- Manajemen akun admin & role/permission.

#### j. Mobile Command Center (monitoring realtime)
- Peta lokasi absen, patroli, dan SOS terbaru.
- Feed realtime absensi/patroli/aktivitas.
- Panel SOS aktif + tombol tindak lanjut; kirim atensi.

### 3.3 Penggajian otomatis & approval berlapis (keputusan Z-Guard)

Gaji dihitung otomatis oleh sistem dari absensi, izin, lembur, dan kasbon. Setiap pengajuan melewati
rantai approval yang diatur admin per jenis pengajuan dan divisi.

| Komponen | Jenis | Cara hitung |
|---|---|---|
| Gaji pokok | Penerimaan | Nominal per pegawai/jabatan |
| Tunjangan tetap (jabatan, komunikasi, transport) | Penerimaan | Nominal bulanan |
| Uang makan | Penerimaan | Tarif harian × hari hadir |
| Lembur | Penerimaan | Kemnaker (PP 35/2021): upah/jam = 1/173 × upah bulanan; hari kerja jam ke-1 1,5×, berikutnya 2×; hari istirahat/libur sesuai tabel resmi (2×, 3×, 4×) |
| BPJS Kesehatan | Potongan | 1% karyawan (4% perusahaan dicatat), dengan batas atas upah |
| BPJS Ketenagakerjaan | Potongan | JHT 2% (perusahaan 3,7%), JP 1% (perusahaan 2%, dengan batas upah), JKK & JKM ditanggung perusahaan |
| PPh 21 | Potongan | TER kategori A/B/C sesuai PTKP; Desember dihitung ulang setahun |
| Kasbon / pinjaman | Potongan | Cicilan bulanan otomatis sampai lunas |
| Tidak hadir | Potongan | (Gaji pokok ÷ hari kerja) × hari tidak hadir yang jenis izinnya bertanda **potong gaji** |
| Terlambat | Potongan | Nonaktif default; bisa diaktifkan admin |

Semua persentase, batas upah, dan tarif disimpan di pengaturan (bisa diubah tanpa ubah kode).

**Jenis izin bawaan** (admin bisa mengubah opsi potong gaji, lampiran, kuota):

| Jenis izin | Potong gaji | Lampiran |
|---|---|---|
| Sakit (surat dokter) | Tidak | Wajib |
| Istri melahirkan / keguguran | Tidak | Wajib |
| Khitanan / baptis anak | Tidak | Opsional |
| Menikah / menikahkan anak | Tidak | Opsional |
| Keluarga inti meninggal | Tidak | Opsional |
| Cuti tahunan | Tidak (mengurangi saldo cuti) | – |
| Acara keluarga | Ya | – |
| Izin pribadi lainnya | Ya | – |
| Alpa (otomatis) | Ya | – |

**Rantai approval bawaan** (approver: atasan langsung, jabatan, role, atau orang tertentu; satu penolakan = Rejected):

| Pengajuan | Rantai |
|---|---|
| Izin / cuti / sakit | Atasan langsung → HRD |
| Lembur | Atasan langsung → Manager → HRD |
| Resign | Manager → HRD → Direktur |
| Koreksi absensi | Atasan langsung → HRD |

Tabel tambahan: `approval_flows`, `approval_flow_steps`, `approval_records`, `loans`, `loan_installments`,
`employee_tax_profiles`, `payroll_settings`; kolom `leave_types.potong_gaji`, `leave_types.kuota_hari`.

---

## 4. Alur Bisnis

### 4.1 Absensi masuk
```mermaid
flowchart TD
  A[Pegawai tekan Absen Masuk] --> B[Ambil GPS + cek mock location]
  B -->|Fake GPS terdeteksi| X[Tolak + catat log]
  B --> C{Dalam radius area?}
  C -->|Tidak| Y[Tolak: di luar jangkauan]
  C -->|Ya| D[Pilih shift - default dari jadwal]
  D --> E[Selfie kamera depan]
  E --> F[Kirim ke server: foto, lat, lng, shift, waktu]
  F --> G[Server validasi ulang radius & waktu]
  G --> H{Jam masuk > jam shift + toleransi?}
  H -->|Ya| I[Status: Terlambat]
  H -->|Tidak| J[Status: Hadir]
  I --> K[Simpan + update dashboard realtime]
  J --> K
```

### 4.2 Patroli QR
```mermaid
flowchart TD
  A[Tambah Patroli] --> B[Scan QR checkpoint]
  B --> C{QR valid & milik area pegawai?}
  C -->|Tidak| X[Tolak]
  C -->|Ya| D{Posisi dekat checkpoint?}
  D -->|Tidak| X
  D -->|Ya| E[Isi status Aman/Tidak Aman, catatan, foto]
  E --> F[Simpan]
  F --> G{Tidak Aman?}
  G -->|Ya| H[Notifikasi ke Supervisor & Command Center]
  G -->|Tidak| I[Masuk laporan patroli]
```

### 4.3 Pengajuan & approval (Izin / Lembur / Resign)
```mermaid
stateDiagram-v2
  [*] --> Pending: Pegawai ajukan
  Pending --> Pending: Pegawai edit
  Pending --> Dibatalkan: Pegawai batalkan
  Pending --> Approved: Atasan/HR setujui
  Pending --> Rejected: Atasan/HR tolak
  Approved --> [*]
  Rejected --> [*]
  Dibatalkan --> [*]
```
- Setiap perubahan status → push notifikasi + tercatat di audit log.
- Izin/Cuti yang approved otomatis mengisi kehadiran pada tanggal terkait (status Izin/Sakit/Cuti).
- Lembur approved masuk ke komponen gaji periode berjalan.
- Resign approved → status pegawai nonaktif per tanggal resign.

### 4.4 Penggajian bulanan
```mermaid
flowchart LR
  A[Tutup periode absensi] --> B[Rekap hadir, telat, alpa, lembur]
  B --> C[Hitung otomatis ATAU import Excel gaji]
  C --> D[Review & koreksi Admin Payroll]
  D --> E[Rilis slip]
  E --> F[Push notifikasi: slip gaji tersedia]
```

### 4.5 SOS & Atensi
```mermaid
sequenceDiagram
  participant P as Pegawai (HP)
  participant S as Server
  participant A as Atasan / Command Center
  P->>S: SOS (lat, lng, waktu)
  S->>A: Push notif + alarm + titik di peta
  A->>S: Tandai ditangani + catatan
  S->>P: Notifikasi "SOS diterima"
  A->>S: Kirim Atensi (ke area/divisi/individu)
  S->>P: Push notif atensi
  P->>S: Tandai sudah dibaca
```

---

## 5. Desain Database

Database: **MySQL 8**. Semua tabel memakai `id`, `created_at`, `updated_at`; tabel transaksi memakai
soft delete (`deleted_at`).

### 5.1 Daftar tabel

**Akun & akses**
- `users` — id, employee_id (nullable untuk admin), username/nip, password, role, is_active, last_login_at, fcm_token
- `roles`, `permissions`, `model_has_roles`, `role_has_permissions` (paket spatie/laravel-permission)

**Organisasi & master**
- `companies` — disiapkan untuk multi-perusahaan (fase lanjut)
- `branches` — nama, alamat
- `departments` — nama (HO, Operasional, Security Services, …)
- `positions` — nama jabatan, level
- `clients` — nama, alamat, PIC, telepon, kontrak_mulai, kontrak_selesai
- `areas` — client_id, branch_id, nama, alamat, latitude, longitude, radius_m
- `shifts` — nama, jam_masuk, jam_pulang, toleransi_menit, lintas_hari (bool)
- `holidays` — tanggal, nama
- `patrol_checkpoints` — area_id, kode, nama, qr_token, latitude, longitude
- `checklist_points` — area_id, kode, nama, qr_token
- `checklist_items` — checklist_point_id, pertanyaan, tipe_jawaban

**Pegawai**
- `employees` — nip, nama, nama_panggilan, foto, jenis_kelamin, tgl_lahir, no_hp, alamat, department_id,
  position_id, branch_id, area_id, supervisor_id (→ employees), status_kepegawaian (kontrak/tetap),
  doj, kontrak_mulai, kontrak_selesai, bank_nama, bank_no_rek, bank_atas_nama, status_aktif
- `employee_documents` — employee_id, jenis (KTP, KTA, kontrak, …), file_path
- `employee_contracts` — riwayat kontrak

**Absensi & jadwal**
- `schedules` — employee_id, tanggal, shift_id, area_id
- `attendances` — employee_id, tanggal, shift_id, area_id,
  jam_masuk, foto_masuk, lat_masuk, lng_masuk, jarak_masuk_m,
  jam_pulang, foto_pulang, lat_pulang, lng_pulang, jarak_pulang_m,
  status (hadir/terlambat/izin/sakit/cuti/alpa/libur), menit_terlambat, menit_pulang_cepat,
  keterangan, device_info, is_mock_location
- `attendance_corrections` — attendance_id, status_baru, keterangan, approval_status

**Pengajuan**
- `leave_types` — nama, potong_cuti (bool), butuh_lampiran (bool)
- `leave_requests` — employee_id, leave_type_id, tgl_mulai, tgl_selesai, lampiran, keterangan,
  status, approved_by, approved_at, catatan_approval
- `overtime_requests` — employee_id, tanggal, jam_mulai, jam_selesai, jenis, lampiran, keterangan, status, approved_by, approved_at
- `resignations` — employee_id, tgl_pengajuan, tgl_resign, alasan, keterangan, lampiran, status, approved_by, approved_at
- `leave_balances` — employee_id, tahun, jatah, terpakai

**Operasional lapangan**
- `patrols` — employee_id, patrol_checkpoint_id, area_id, waktu, status (aman/tidak_aman), keterangan, foto, lat, lng
- `checklists` — employee_id, checklist_point_id, waktu, lat, lng, catatan
- `checklist_answers` — checklist_id, checklist_item_id, jawaban, foto
- `activities` — employee_id, area_id, waktu, perimeter, keterangan, lampiran, lat, lng
- `sos_alerts` — employee_id, waktu, lat, lng, status (aktif/ditangani), ditangani_oleh, catatan
- `attentions` — dibuat_oleh, judul, isi, target_type (semua/area/divisi/individu), target_id
- `attention_reads` — attention_id, employee_id, dibaca_at

**Penggajian**
- `payroll_periods` — bulan, tahun, department_id, status (draft/rilis)
- `payslips` — payroll_period_id, employee_id, total_penerimaan, total_potongan, take_home_pay, dirilis_at
- `payslip_items` — payslip_id, tipe (penerimaan/potongan), nama_komponen, nominal
- `salary_components` — komponen default per pegawai/jabatan (gaji pokok, tunjangan, BPJS, …)

**Sistem**
- `notifications` — tabel notifikasi Laravel
- `settings` — key, value
- `audit_logs` — user_id, aksi, model, model_id, data_lama, data_baru, ip

### 5.2 ERD inti
```mermaid
erDiagram
  CLIENTS ||--o{ AREAS : memiliki
  BRANCHES ||--o{ AREAS : membawahi
  AREAS ||--o{ EMPLOYEES : penempatan
  DEPARTMENTS ||--o{ EMPLOYEES : divisi
  POSITIONS ||--o{ EMPLOYEES : jabatan
  EMPLOYEES ||--o{ EMPLOYEES : atasan
  EMPLOYEES ||--|| USERS : akun
  SHIFTS ||--o{ SCHEDULES : dipakai
  EMPLOYEES ||--o{ SCHEDULES : dijadwalkan
  EMPLOYEES ||--o{ ATTENDANCES : absen
  SHIFTS ||--o{ ATTENDANCES : shift
  EMPLOYEES ||--o{ LEAVE_REQUESTS : mengajukan
  LEAVE_TYPES ||--o{ LEAVE_REQUESTS : jenis
  EMPLOYEES ||--o{ OVERTIME_REQUESTS : mengajukan
  EMPLOYEES ||--o{ RESIGNATIONS : mengajukan
  AREAS ||--o{ PATROL_CHECKPOINTS : punya
  PATROL_CHECKPOINTS ||--o{ PATROLS : discan
  EMPLOYEES ||--o{ PATROLS : melakukan
  AREAS ||--o{ CHECKLIST_POINTS : punya
  CHECKLIST_POINTS ||--o{ CHECKLISTS : discan
  EMPLOYEES ||--o{ ACTIVITIES : melapor
  EMPLOYEES ||--o{ SOS_ALERTS : mengirim
  PAYROLL_PERIODS ||--o{ PAYSLIPS : berisi
  EMPLOYEES ||--o{ PAYSLIPS : menerima
  PAYSLIPS ||--o{ PAYSLIP_ITEMS : rincian
```

---

## 6. Arsitektur Teknis

```mermaid
flowchart LR
  M[Flutter App<br/>Android & iOS] -->|REST API + Sanctum token| API
  W[Browser Admin] -->|Session| WEB
  subgraph Server Laravel 11
    API[API /api/v1]
    WEB[Web Admin]
    Q[Queue Worker]
    R[Reverb WebSocket]
  end
  API --> DB[(MySQL 8)]
  WEB --> DB
  Q --> DB
  API --> S3[(Object Storage<br/>foto & lampiran)]
  Q --> FCM[Firebase Cloud Messaging]
  Q --> REDIS[(Redis)]
  R --> W
```

### 6.1 Backend & Web Admin — Laravel 11 (PHP 8.3)
| Kebutuhan | Pilihan |
|---|---|
| Panel admin | **Filament 3** (CRUD, tabel, filter, form, dashboard widget cepat dibuat) |
| Auth API mobile | Laravel Sanctum (token per device) |
| Role & permission | spatie/laravel-permission |
| Antrian & cache | Redis + Laravel Horizon |
| Realtime | Laravel Reverb (WebSocket) untuk dashboard & command center |
| Push notifikasi | Firebase Cloud Messaging (kreait/laravel-firebase) |
| PDF | barryvdh/laravel-dompdf (slip, formulir, laporan) |
| Excel | maatwebsite/excel (import pegawai & gaji, export laporan) |
| QR | simplesoftwareio/simple-qrcode |
| Gambar | intervention/image (kompres & watermark foto) |
| Audit | spatie/laravel-activitylog |
| Peta | Leaflet + OpenStreetMap (gratis) atau Google Maps |
| Testing | Pest |

Struktur kode per modul (domain):
```
app/
  Domain/{Attendance,Patrol,Checklist,Activity,Leave,Overtime,Resignation,Payroll,Employee,MasterData,Sos}/
    Models/ Actions/ Services/ Policies/ Events/
  Http/Controllers/Api/V1/
  Filament/Resources/  Filament/Pages/  Filament/Widgets/
```

### 6.2 Endpoint API mobile (v1)
| Method | Endpoint | Fungsi |
|---|---|---|
| POST | /auth/login, /auth/logout | login NIP, logout |
| GET/PUT | /me, /me/photo, /me/password | profil |
| GET | /home | greeting, shift, rekap bulan, 7 hari |
| GET | /shifts/today | daftar shift + default dari jadwal |
| POST | /attendances/check-in, /attendances/check-out | absen (multipart foto) |
| GET | /attendances?from&to | history |
| POST | /attendances/{id}/correction | koreksi keterangan |
| GET/POST/PUT/DELETE | /leave-requests | izin |
| GET/POST/PUT/DELETE | /overtime-requests | lembur |
| GET/POST | /resignations | resign |
| POST | /patrols/scan | validasi QR → data checkpoint |
| GET/POST | /patrols | patroli |
| POST | /checklists/scan, GET/POST /checklists | ceklis |
| GET/POST | /activities | aktivitas |
| GET | /payslips, /payslips/{id}, /payslips/{id}/pdf | slip gaji |
| POST | /sos | kirim SOS |
| GET | /attentions, POST /attentions/{id}/read | atensi |
| GET | /lookups/leave-types, /overtime-types, /resign-reasons | data dropdown |
| GET | /documents/{type}/{id}/pdf | cetak formulir |

### 6.3 Aplikasi Mobile — Flutter 3
| Kebutuhan | Paket |
|---|---|
| State management | Riverpod |
| HTTP | Dio (interceptor token, retry) |
| Kamera selfie | camera (paksa kamera depan) |
| Lokasi | geolocator (+ deteksi mock location di Android) |
| Scan QR | mobile_scanner |
| Push | firebase_messaging + flutter_local_notifications |
| Penyimpanan lokal | Hive / Isar (cache + antrian offline) |
| Upload file | file_picker, image_picker (hanya untuk lampiran, bukan selfie) |
| PDF view | syncfusion_flutter_pdfviewer / printing |
| WhatsApp | url_launcher (wa.me/<nomor atasan>) |

Struktur folder: `lib/features/<fitur>/{data,domain,presentation}`, `lib/core/{api,theme,router,utils}`.
Desain UI mengikuti tampilan Z-Guard sekarang (kartu putih, gradasi biru-ungu, ikon menu besar).

---

## 7. Keamanan & Aturan Bisnis

### Anti kecurangan absensi & patroli
- Validasi radius dilakukan **ulang di server** (rumus Haversine), bukan hanya di HP.
- Deteksi **mock location / fake GPS** dan root/emulator (Android) → tolak + catat.
- Selfie hanya dari **kamera langsung**; foto diberi **watermark** waktu, nama, koordinat.
- Waktu absen memakai **jam server**, bukan jam HP.
- QR patroli berisi token acak (bukan teks biasa); bisa di-regenerate jika bocor; posisi scan harus dekat checkpoint.
- (Opsional, fase lanjut) face matching selfie vs foto profil.
- Satu akun hanya aktif di satu device (opsional, bisa diatur).

### Aturan bisnis default (perlu konfirmasi)
- Terlambat = jam masuk > jam shift + toleransi (default 0 menit, bisa diatur per shift).
- Absen pulang hanya bisa setelah absen masuk; satu absensi per shift per hari.
- Hari tanpa absen dan tanpa izin pada hari kerja terjadwal = **Alpa** (dihitung saat tutup hari).
- Resign wajib diajukan minimal **30 hari** sebelum tanggal resign.
- Lampiran: izin JPG/PNG/GIF; lembur & aktivitas JPG/JPEG/DOC/PDF; maks 5 MB.

### Keamanan sistem
- HTTPS wajib, password di-hash (bcrypt), rate limit login, kunci akun setelah gagal berulang.
- File foto disimpan privat (URL bertanda tangan/sementara).
- Audit log untuk semua perubahan data penting dan approval.
- Backup database harian + retensi 30 hari; backup storage mingguan.
- Kepatuhan **UU PDP** (perlindungan data pribadi): akses data pribadi dibatasi sesuai role.

---

## 8. Kebutuhan Non-Fungsional

| Aspek | Target |
|---|---|
| Skala | ±1.000–5.000 pegawai, puluhan klien & ratusan area (saat ini ±260 pegawai) |
| Performa | Respon API < 500 ms (tanpa upload); upload foto dikompres ≤ 300 KB |
| Ketersediaan | 99,5% |
| Koneksi buruk | Data patroli/aktivitas bisa disimpan offline dan dikirim otomatis saat online (absensi tetap butuh online untuk validasi jam server) |
| Android minimum | Android 8.0 (API 26) |
| Hosting | VPS (mis. 4 vCPU / 8 GB RAM) + object storage; atau cloud lokal Indonesia |
| Bahasa | Bahasa Indonesia |

---

## 9. Roadmap Pengerjaan

| Fase | Isi | Hasil |
|---|---|---|
| **0. Persiapan** | Finalisasi rancangan ini, jawab pertanyaan terbuka, desain UI (Figma), setup repo, server staging, CI | Spesifikasi & desain disetujui |
| **1. Fondasi + Absensi** | Auth, role, Master Data (klien, area, jabatan, cabang, departemen, shift, libur), Data Pegawai + import, absen selfie+GPS, beranda mobile, history, dashboard dasar | Absensi bisa dipakai uji coba — **selesai** (plus multi-perusahaan white label) |
| **2. Pengajuan & Approval** | Izin/cuti/sakit, lembur, resign, koreksi absen, inbox approval, push notifikasi, cetak formulir | Alur pengajuan lengkap — **selesai** (push FCM: server siap, aplikasi menyusul) |
| **3A–3B. Penggajian** | Komponen gaji per jabatan/pegawai, import gaji Excel, BPJS & PPh 21 (TER + Pasal 17 akhir tahun), kasbon, hitung otomatis dari absensi, lembur & izin, persetujuan periode, slip gaji web & aplikasi (PDF), laporan bank/BPJS/PPh 21 | Slip gaji digital — **selesai** (lihat `Rencana_Fase3.md`) |
| **3C. Keuangan (General Ledger)** | Bagan akun, jurnal berpasangan, posting otomatis dari payroll, laporan keuangan | Pembukuan terpadu |
| **3D. Aset & CAPEX/OPEX** | Pengajuan pengeluaran berbasis nominal, register aset, penyusutan | Kontrol pengeluaran & aset |
| **4. Operasional Lapangan** | QR patroli & ceklis (generate/cetak QR), patroli, ceklis, aktivitas, jadwal/schedule, laporan absensi/schedule/patroli/aktivitas (PDF/Excel) | Monitoring security lengkap |
| **5. Realtime & Rilis** | SOS, atensi, command center (peta + feed realtime), WhatsApp, pengaturan web, audit, uji beban, rilis Play Store (& App Store bila perlu) | Go-live |
| **Lanjutan (all-in-one)** | Invoice ke klien, inventaris, CRM klien, rekrutmen, portal klien, multi-perusahaan | Sistem manajemen perusahaan terpadu |

---

## 10. Pertanyaan Terbuka untuk Z-Guard

Sudah dijawab:
- [x] Gaji dihitung otomatis oleh sistem.
- [x] Approval berlapis, rantai diatur per jenis pengajuan dan divisi.
- [x] Migrasi data lama tidak diperlukan.
- [x] Lembur memakai aturan Kemnaker (PP 35/2021).
- [x] Potongan: BPJS KS & TK, PPh 21 TER, kasbon; tidak hadir dipotong sesuai jenis izin.

Belum dijawab:
- [ ] Daftar lengkap jenis izin, jenis lembur, alasan resign (default sistem tersedia, mohon dikoreksi).
- [ ] Contoh form ceklis yang dipakai sekarang.
- [ ] Divisi/cabang tetap atau bertambah? Perlu multi-perusahaan?
- [ ] Aplikasi iOS dibutuhkan, atau Android saja?
- [ ] Hosting & domain tetap di zguard.cigshr.com? Server disediakan siapa?
- [ ] WhatsApp cukup wa.me, atau perlu WhatsApp Business API?
- [ ] Klien perlu portal login untuk melihat laporan areanya?
- [ ] Perlu pencocokan wajah otomatis, atau cukup selfie + pengecekan manual?
