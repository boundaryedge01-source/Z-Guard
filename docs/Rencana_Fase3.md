# Rencana Teknis Fase 3: Payroll, Keuangan (General Ledger), dan Aset CAPEX/OPEX

> Status: **3A, 3B, 3C, dan 3D selesai** (Desember 2026).
> Angka tarif yang disebut di sini adalah nilai awal pengaturan, bukan konstanta di kode; semuanya bisa diubah admin
> dan berlaku per tanggal.
>
> Keputusan yang diambil untuk 3A/3B: periode = bulan kalender; gaji = bawaan per jabatan + ubah per pegawai (plus
> import Excel); PDF slip memakai `barryvdh/laravel-dompdf`; e-Bupot belum (cukup rekap Excel PPh 21); alpa otomatis
> menunggu modul jadwal (Fase 4), sementara HR bisa menandai absensi `alpa` secara manual.
>
> Hasil 3A/3B singkatnya:
> - Web admin → **Penggajian**: Periode Gaji (hitung, ajukan, setujui, rilis, kunci; laporan rekap, transfer bank, BPJS,
>   PPh 21, PDF semua slip), Komponen Gaji, Gaji per Jabatan, Gaji Pegawai (PTKP, BPJS, import/export Excel), Tarif
>   BPJS & Pajak, Tabel TER PPh 21; Pengajuan → **Kasbon**.
> - Aplikasi: menu **Slip Gaji** (rincian + unduh PDF) dan **Kasbon** (sisa, jadwal cicilan, formulir).
> - Belum ada slip Januari–November di sistem → slip Desember diberi peringatan karena PPh 21 setahun hanya dihitung
>   dari bulan yang tercatat. Fitur saldo awal tahun (bruto & PPh 21 yang sudah dipotong sebelum memakai Z-Guard)
>   bisa ditambahkan bila dibutuhkan.

> Keputusan untuk 3C/3D: dikerjakan sekaligus; alur pengeluaran bawaan (bisa diubah di Alur Approval) OPEX ≤ Rp5 jt
> Atasan → Keuangan, OPEX > Rp5 jt dan CAPEX Atasan → Keuangan → Direktur; tahun buku = tahun kalender dengan input
> saldo awal; invoice/piutang klien belum (pendapatan lewat jurnal manual).
>
> Hasil 3C/3D singkatnya:
> - Web admin → **Keuangan**: Bagan Akun, Jurnal (manual dengan approval Keuangan → Direktur; nomor tanpa celah; batal
>   = jurnal balik), Periode Buku (tutup/buka, tutup tahun), Saldo Awal, Pusat Biaya, Laporan Keuangan (Neraca Saldo,
>   Laba Rugi per pusat biaya, Neraca, Buku Besar; Excel), Pembayaran Gaji (jurnal bayar gaji, setor BPJS/PPh 21,
>   cairkan kasbon). Periode gaji mendapat tautan jurnal dan tombol *Posting jurnal gaji* untuk periode lama.
> - Web admin → **Aset**: Pengajuan Pengeluaran (catat realisasi → jurnal), Daftar Aset (label QR, terima, serahkan,
>   kembalikan, lepas), Kategori Aset (PMK 72/2023), Kategori Pengeluaran, Anggaran, Penyusutan (otomatis tiap tanggal 1).
> - Aplikasi: Profil → **Pengajuan pengeluaran** dan **Aset saya** (konfirmasi terima); notifikasi serah terima aset.
> - Perbedaan dari rancangan awal: penyusutan diposting satu jurnal per bulan (baris per pusat biaya), bukan satu jurnal
>   per pusat biaya; label QR memakai `chillerlan/php-qrcode` yang sudah terpasang bersama Filament (tanpa paket baru).

## 1. Ruang lingkup dan urutan roadmap

Usulan urutan baru (mengganti tabel di `Rancangan_Sistem_ZGuard.md` §9 setelah disetujui):

| Fase | Isi |
| --- | --- |
| 1–2 | Absensi, pengajuan & approval, keamanan data (selesai) |
| **3A** | Payroll inti: komponen gaji, BPJS, PPh 21 TER, kasbon, perhitungan & persetujuan periode |
| **3B** | Slip gaji (web + aplikasi), file transfer bank, laporan BPJS & PPh 21 |
| **3C** | General Ledger: bagan akun, jurnal berpasangan, posting otomatis dari payroll, laporan keuangan |
| **3D** | Aset & pengeluaran CAPEX/OPEX: pengajuan berbasis nominal lewat `ApprovalService`, register aset, penyusutan |
| 4 | Operasional lapangan (patroli QR, ceklis, aktivitas, jadwal) — dipindah dari Fase 3 |
| 5 | Realtime (SOS, atensi, command center) & rilis Play Store |

Setiap sub-fase selesai dengan test hijau, migrasi aman untuk data yang ada, dan rilis terpisah.

## 2. Prinsip lintas modul

**Uang**
- Disimpan sebagai **bilangan bulat rupiah** (tanpa desimal, tanpa float). Pembulatan mengikuti aturan tiap
  komponen (mis. PPh 21 dibulatkan ke bawah ke rupiah penuh).
- Semua nominal **terenkripsi** dengan cast baru `EncryptedMoney` (AES-256-GCM, sub-kunci `columns` per
  perusahaan dari A2). Yang tidak dienkripsi: tanggal, status, kode akun, ID, persentase tarif di pengaturan.

**Konsekuensi enkripsi nominal (trade-off yang disengaja)**
- Database tidak bisa `SUM`, `ORDER BY`, atau memfilter nominal. Total dihitung di aplikasi setelah dekripsi.
- Estimasi beban: 2.000 pegawai × ±25 komponen = 50 ribu dekripsi per periode, sekitar 1–2 detik. Aman untuk
  skala Z-Guard; perhitungan berjalan sebagai job antrean dengan progres di layar.
- Ringkasan per periode disimpan terenkripsi agar dashboard cepat: `payroll_period_totals` dan
  `account_period_balances`. Dihitung ulang setiap kali data periode itu berubah.
- Laporan Excel/PDF dibangun secara streaming (chunk 500 baris) agar memori stabil.

**Persetujuan dan audit**
- Semua yang butuh persetujuan memakai `ApprovalService` yang sudah ada, ditambah **jenis pengajuan baru**:
  - `loan` — kasbon;
  - `payroll_run` — periode gaji;
  - `expenditure` — CAPEX/OPEX;
  - `journal` — jurnal manual.
- Alur bisa diatur per departemen di menu Alur Approval.
- Log audit berantai (A4) mencatat: hitung, setujui, rilis, dan kunci periode; export bank/BPJS/PPh; posting dan void
  jurnal; perubahan aset. Hanya ID, jumlah baris, dan nama kolom yang dicatat, tanpa nominal.

**Hak akses**

| Permission | Superadmin | Admin HR | Admin Payroll | Finance (role baru) | Supervisor | Pegawai |
| --- | --- | --- | --- | --- | --- | --- |
| `payroll.view` / `payroll.manage` | ✓ | – | ✓ | lihat | – | – |
| `payroll.approve` | ✓ | lewat alur | lewat alur | lewat alur | – | – |
| `finance.*` (GL) | ✓ | – | lihat | ✓ | – | – |
| `assets.*` | ✓ | lihat | – | ✓ | ajukan | – |
| Slip sendiri | – | – | – | – | – | ✓ (aplikasi) |

Supervisor tidak pernah melihat gaji bawahannya.

## 3. Fase 3A — Payroll inti

### 3.1 Data master

| Tabel | Isi | Terenkripsi |
| --- | --- | --- |
| `salary_components` | kode, nama, jenis (penerimaan/potongan/benefit perusahaan), cara hitung (`fixed`, `daily` × hari hadir, `overtime`, `formula` bawaan), masuk dasar BPJS?, objek PPh 21?, akun GL | – |
| `employee_salaries` | pegawai, berlaku mulai, gaji pokok, tunjangan tetap (per komponen) | nominal |
| `employee_tax_profiles` | pegawai, status PTKP (TK/0 … K/3), kategori TER (diturunkan otomatis A/B/C), metode (gross / gross-up, bawaan gross) | – |
| `employee_bpjs_profiles` | ikut BPJS Kes/TK?, kelas risiko JKK, tanggal mulai; nomor BPJS sudah ada dan terenkripsi di `employees` | – |
| `payroll_rates` | tarif dan batas upah **berlaku per tanggal**: BPJS Kes 4% + 1% (batas upah Rp12 juta), JHT 3,7% + 2%, JP 2% + 1% (batas upah diperbarui tiap Maret), JKK sesuai kelas risiko, JKM 0,3%, biaya jabatan 5% maks. Rp6 juta/tahun, PTKP, tarif Pasal 17 | – |
| `ter_rates` | tabel TER bulanan PP 58/2023 kategori A/B/C (rentang bruto → tarif), di-seed dan berversi | – |
| `loans`, `loan_installments` | kasbon: pokok, tenor, cicilan per bulan, sisa | nominal |

### 3.2 Input dari Fase 1–2 (tanpa input ulang)

- **Hari hadir** dari `attendances` dipakai untuk uang makan / transport harian.
- **Tidak hadir yang dipotong**: izin yang jenisnya `deducts_salary = true` ditambah alpa.
  Potongan = (gaji pokok ÷ hari kerja periode) × hari.
- **Terlambat** (nonaktif bawaan) memakai menit terlambat dari absensi.
- **Lembur** yang disetujui memakai rincian `OvertimeCalculator` (jam × pengali PP 35/2021).
  Upah per jam = 1/173 × upah bulanan (gaji pokok + tunjangan tetap).
- **Resign** yang disetujui membuat gaji bulan terakhir prorata, dan PPh 21 dihitung setahun di bulan itu.
- **Kasbon** yang disetujui (jenis `loan`) dipotong per cicilan otomatis sampai lunas, dan tidak melebihi batas
  persentase gaji bersih di pengaturan.

### 3.3 Perhitungan (pure, bisa diuji)

`App\Domain\Payroll\PayrollCalculator::calculate(PayrollInput): PayslipResult`, tanpa akses database.

1. **Penerimaan:** gaji pokok (prorata bila masuk/keluar di tengah periode), tunjangan tetap, komponen harian,
   lembur.
2. **Dasar BPJS** = gaji pokok + tunjangan tetap, dibatasi batas upah tiap program. Hasilnya:
   - iuran pegawai (potongan);
   - iuran perusahaan (benefit, dicatat untuk GL).
3. **Bruto PPh 21** = penerimaan + premi JKK, JKM, dan BPJS Kesehatan bagian perusahaan.
   Iuran JHT/JP perusahaan tidak termasuk.
4. **PPh 21:**
   - **Januari–November:** bruto × tarif TER bulanan sesuai kategori PTKP.
   - **Desember, atau bulan terakhir kerja:** dihitung setahun dengan tarif Pasal 17, lalu dikurangi PPh 21
     yang sudah dipotong di masa sebelumnya.
     - PKP = bruto setahun − biaya jabatan − iuran JHT/JP pegawai − PTKP.
   - THR/bonus dihitung TER di bulan pembayaran.
5. **Potongan:** BPJS pegawai, PPh 21, kasbon, tidak hadir, terlambat.
6. **Take home pay** = penerimaan − potongan. Bila negatif, potongan kasbon dikurangi dulu dan diberi peringatan.

Setiap slip menyimpan **snapshot input dan tarif** (terenkripsi) sehingga hasil bisa direproduksi dan diaudit,
walaupun tarif atau gaji pegawai berubah kemudian.

### 3.4 Alur periode

```mermaid
flowchart LR
  A[Buat periode + tanggal cut-off] --> B[Hitung (job antrean)]
  B --> C[Review & koreksi manual per komponen, wajib alasan]
  C --> B
  C --> D[Ajukan persetujuan: payroll_run]
  D --> E[Disetujui]
  E --> F[Rilis slip + notifikasi]
  F --> G[Posting jurnal 3C]
  G --> H[Kunci periode]
```

- Status periode: `draft` → `calculated` → `in_approval` → `approved` → `released` → `locked`.
  Hitung ulang hanya bisa dilakukan saat `draft`/`calculated`.
- Absensi, izin, dan lembur di tanggal periode yang sudah `approved` tidak bisa diubah lagi. Koreksi masuk ke
  periode berikutnya sebagai komponen penyesuaian.
- Alur persetujuan bawaan `payroll_run`: Admin Payroll → HRD → Direktur.
- **Tabel:**
  - `payroll_periods`;
  - `payslips` (total terenkripsi + snapshot);
  - `payslip_items` (komponen, nominal terenkripsi);
  - `payroll_period_totals` (terenkripsi).

### 3.5 Pengujian 3A

- **Kasus emas PPh 21:** contoh resmi lampiran PMK 168/2023 untuk tiap kategori TER, serta perhitungan setahun
  Desember termasuk pegawai keluar di tengah tahun.
- **BPJS:** di bawah dan di atas batas upah; pegawai tidak ikut BPJS.
- **Lembur dan potongan:**
  - lembur hari kerja dan libur;
  - prorata masuk/keluar;
  - potongan izin `deducts_salary`;
  - kasbon lunas di tengah periode.
- **Keamanan:** nominal di database bukan angka asli; Supervisor ditolak; periode terkunci menolak hitung ulang.

## 4. Fase 3B — Slip gaji, laporan, dan aplikasi

- **Web:** slip per pegawai (cetak), rekap periode, export Excel (streaming).
- **Aplikasi (menu Slip Gaji dan Kasbon yang sekarang "Segera"):**
  - `GET /api/v1/payslips`;
  - `GET /api/v1/payslips/{id}`;
  - `GET /api/v1/payslips/{id}/pdf`;
  - `GET|POST /api/v1/loans`.

  Hanya slip yang sudah `released` milik pegawai itu yang bisa dibuka, dan setiap pembukaan slip dicatat di log
  audit.
- **PDF slip:** dibuat saat diminta, tidak disimpan. Ini butuh paket PDF baru (usulan: `barryvdh/laravel-dompdf`),
  **perlu persetujuan Anda**. Alternatifnya halaman HTML siap cetak seperti formulir pengajuan saat ini.
- **File transfer bank:** CSV per bank. Formatnya menunggu daftar bank yang dipakai.
- **Laporan BPJS:** rekap iuran per program. **Laporan PPh 21:** rekap bulanan dan data bukti potong untuk
  e-Bupot. Format impor DJP menyusul setelah dikonfirmasi.

## 5. Fase 3C — General Ledger

### 5.1 Struktur

| Tabel | Isi | Terenkripsi |
| --- | --- | --- |
| `accounts` | kode, nama, tipe (aset/kewajiban/ekuitas/pendapatan/beban), saldo normal, induk, bisa diposting?, aktif | – |
| `fiscal_periods` | tahun-bulan, status (`open`/`closed`) | – |
| `cost_centers` | dimensi biaya: klien, area, departemen. Biaya tenaga kerja per klien adalah angka kunci bisnis outsourcing | – |
| `journals` | nomor, tanggal, periode, sumber (`payroll_period`, `expenditure`, `asset_depreciation`, `manual`), status (`draft`/`posted`/`void`), keterangan | keterangan |
| `journal_lines` | jurnal, akun, pusat biaya, debit, kredit, memo | debit, kredit, memo |
| `account_period_balances` | akun × periode × pusat biaya: mutasi debit/kredit dan saldo | nominal |

- **Bagan akun bawaan** (bisa diubah) untuk perusahaan jasa outsourcing:
  - kas, bank;
  - piutang usaha, piutang karyawan (kasbon);
  - aset tetap, akumulasi penyusutan;
  - utang gaji, utang BPJS, utang PPh 21;
  - beban gaji, beban BPJS perusahaan, beban penyusutan, beban operasional;
  - pendapatan jasa.
- **Aturan jurnal** (dicek di aplikasi karena nominal terenkripsi):
  - total debit = total kredit, minimal dua baris, dan hanya akun yang bisa diposting;
  - periode harus `open`;
  - jurnal `posted` tidak bisa diubah — koreksinya dengan **jurnal pembalik** (void + jurnal baru).

  Penomoran per tahun tanpa celah.

### 5.2 Posting otomatis

| Kejadian | Jurnal |
| --- | --- |
| Payroll dirilis | Dr Beban gaji & tunjangan, Dr Beban BPJS perusahaan · Cr Utang gaji (THP), Cr Utang BPJS (pegawai + perusahaan), Cr Utang PPh 21, Cr Piutang karyawan (cicilan kasbon) — per pusat biaya penempatan pegawai |
| Gaji dibayar (konfirmasi transfer) | Dr Utang gaji · Cr Bank |
| Setor BPJS / PPh 21 | Dr Utang BPJS / Utang PPh 21 · Cr Bank |
| Kasbon dicairkan | Dr Piutang karyawan · Cr Kas/Bank |
| Pengeluaran OPEX disetujui & dibayar | Dr Beban (akun kategori) · Cr Bank/Utang usaha |
| Aset CAPEX diterima | Dr Aset tetap · Cr Bank/Utang usaha |
| Penyusutan bulanan | Dr Beban penyusutan · Cr Akumulasi penyusutan |
| Pelepasan aset | Dr Akumulasi + Kas/Bank, Dr/Cr Laba/rugi pelepasan · Cr Aset tetap |

Posting otomatis idempoten: satu sumber hanya punya satu jurnal aktif.

### 5.3 Laporan

- Buku besar per akun, neraca saldo, laba rugi, neraca.
- Laba rugi per pusat biaya (per klien/area).
- Semua laporan dibangun dari `account_period_balances` yang sudah didekripsi di aplikasi.
- Export Excel tercatat di log audit.
- **Tutup buku bulanan:**
  - periode dikunci setelah semua jurnal sumber terposting;
  - posting penutup akhir tahun ke laba ditahan.

## 6. Fase 3D — Aset dan pengeluaran CAPEX/OPEX

### 6.1 Pengajuan pengeluaran (`expenditure`, lewat `ApprovalService`)

- **Isi:** jenis (CAPEX / OPEX), kategori, item & jumlah, estimasi nominal, vendor, alasan, lampiran (penawaran),
  departemen / pusat biaya. Nominal, alasan, dan lampiran terenkripsi.
- **Alur berbasis nominal:** langkah alur approval mendapat syarat opsional `min_amount`. Syarat dievaluasi di
  aplikasi saat pengajuan dibuat, lalu langkah disalin seperti sekarang. Contoh bawaan:
  - OPEX ≤ Rp5 juta: Atasan → Finance;
  - OPEX > Rp5 juta: Atasan → Finance → Direktur;
  - CAPEX: Atasan → Finance → Direktur (selalu).
- **Anggaran:** opsional per departemen per tahun (terenkripsi). Sisa anggaran ditampilkan ke penyetuju, dan
  pengajuan yang melebihi anggaran diberi peringatan tanpa diblokir.
- **Setelah disetujui:** catat realisasi (nominal aktual, tanggal bayar, bukti), lalu jurnal (§5.2).
  CAPEX membuat aset berstatus *menunggu penerimaan*.

### 6.2 Register aset

| Tabel | Isi |
| --- | --- |
| `asset_categories` | nama, metode penyusutan (garis lurus / saldo menurun), umur manfaat (mengacu kelompok harta PMK 72/2023), akun aset / akumulasi / beban |
| `assets` | kode + QR label, nama, kategori, nomor seri, lokasi (cabang/area/klien), pemegang (pegawai), tanggal perolehan, harga perolehan & nilai sisa (terenkripsi), status (aktif, dipinjam, rusak, dilepas), asal pengajuan |
| `asset_assignments` | serah terima ke pegawai/pos (mis. HT, senter, rompi) dengan tanda tangan digital di aplikasi |
| `asset_depreciations` | jadwal per bulan (terenkripsi), status posting |
| `asset_disposals` | jual / hapus / hilang, nilai, jurnal |

- **Penyusutan:** tugas terjadwal awal bulan membuat jurnal penyusutan per kategori dan pusat biaya.
- **Aplikasi pegawai:** daftar aset yang dipegang dan konfirmasi serah terima.

## 7. Dampak ke sistem yang ada

- `RequestType` mendapat `loan`, `payroll_run`, `expenditure`, `journal`. Inbox approval, notifikasi, log audit,
  dan Alur Approval otomatis ikut.
- `ApprovalFlowStep` mendapat kolom `min_amount`, `max_amount`, dan `kind` (nullable).
- `EncryptedColumns` diperluas agar `zguard:crypto-rotate` mencakup semua nominal baru.
- Role baru `finance`, ditambah permission `payroll.*`, `finance.*`, `assets.*` lewat `RoleSeeder` + migrasi re-seed
  seperti `employees.sensitive`.
- Tidak ada layanan eksternal baru. Satu-satunya dependensi yang mungkin ditambah adalah paket PDF (§4).

## 8. Pertanyaan untuk Anda sebelum mulai

1. Periode gaji: bulan kalender, atau cut-off (mis. 21–20)? Tanggal bayar?
2. Komponen gaji aktual Zeta Karya (tunjangan apa saja, uang makan/transport harian berapa)? Gaji per jabatan atau per
   pegawai?
3. Kelas risiko JKK yang dipakai perusahaan?
4. Data PTKP pegawai (status nikah & tanggungan) akan diisi HR, atau di-import?
5. Bank untuk transfer gaji (untuk format file)?
6. Perlu export e-Bupot PPh 21 di Fase 3B, atau cukup rekap Excel dulu?
7. Boleh menambah paket PDF (`barryvdh/laravel-dompdf`) untuk slip gaji di aplikasi?
8. Invoice ke klien / piutang usaha masuk Fase 3C, atau fase berikutnya?
9. Batas nominal dan rantai persetujuan CAPEX/OPEX, serta perlu anggaran per departemen?
10. Tahun buku = tahun kalender? Ada saldo awal akun yang perlu dimasukkan?
