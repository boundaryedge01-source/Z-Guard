# Arah Desain Z-Guard

Dokumen ini jadi acuan tampilan untuk web admin, panel pemilik, aplikasi Android, slip/cetakan PDF, dan materi
presentasi. Kalau ada keputusan tampilan baru, cocokkan dengan dokumen ini dulu.

## Siapa yang dilayani

- **Pembaca utama**: pemilik dan direksi perusahaan outsourcing/BUJP, HRD, bagian gaji, dan keuangan.
- **Cara mereka memakainya**: setiap hari, di kantor, untuk mengambil keputusan soal uang dan orang.
- **Yang mereka butuhkan**: rasa tenang, data yang jelas, dan tampilan yang tidak terasa seperti mainan.

Pegawai lapangan memakai aplikasi di HP di luar ruangan: tombolnya harus besar, kontrasnya tinggi, dan teksnya pendek.

**Bahasa visual**: laporan bank atau konsultan. Rapi, serius, banyak ruang kosong, angka mudah dibaca.

**Dial**: ENERGY 1 / RHYTHM 2 / MOTION 1. Tenang, struktur konsisten dengan sedikit variasi, dan gerak hanya pada hover
serta transisi bawaan.

## Warna

| Token | Nilai | Dipakai untuk | Alasan |
| --- | --- | --- | --- |
| `navy` (utama) | `#1F3A5F` | Tombol utama, tautan aktif, judul dokumen, menu aktif | Biru tua dipakai bank dan asuransi: terbaca serius dan tepercaya |
| `navy-dark` | `#152A45` | Hover tombol utama | Turunan navy |
| `navy-50` | `#EEF2F7` | Latar menu aktif, baris terpilih | Turunan navy, cukup terang untuk teks navy |
| `ink` | `#0F172A` | Teks utama | Kontras tinggi tanpa hitam pekat |
| `slate-600` | `#475569` | Teks pendukung | Lolos AA di atas putih (7,6:1) |
| `line` | `#E2E8F0` | Garis tabel dan kartu | Pemisah yang tenang |
| `canvas` | `#F8FAFC` | Latar halaman | Membedakan kartu putih tanpa bayangan |
| `amber` (aksen) | `#B45309` | **Hanya** penanda "perlu tindakan Anda" (menunggu persetujuan) | Satu-satunya aksen, supaya hal yang mendesak langsung terlihat |
| `success` / `danger` | `#15803D` / `#B91C1C` | Status hadir/disetujui, terlambat/ditolak | Hanya untuk status, tidak untuk hiasan |

Logo dan warna perusahaan penyewa (white label) tetap menggantikan `navy` bila diatur di panel pemilik. Warna bawaan
perusahaan baru adalah `#1F3A5F`.

Larangan:
- gradasi;
- warna ungu/indigo bawaan;
- glow;
- lebih dari satu aksen;
- warna status sebagai dekorasi.

## Huruf

**IBM Plex Sans** (lisensi SIL OFL 1.1), berat 400, 500, 600, 700. Alasannya: dirancang IBM untuk perangkat lunak
perusahaan, lebar huruf hemat untuk tabel padat, dan angkanya jelas untuk gaji serta laporan keuangan.

- File disimpan sendiri (`backend/public/fonts/plex/`, `mobile/assets/fonts/`), tanpa CDN pihak ketiga.
- Angka di tabel dan nominal memakai `font-variant-numeric: tabular-nums`.
- Judul memakai huruf biasa, bukan kapital semua. Tidak ada label kapital berjarak lebar.

Skala web:

| Ukuran | Dipakai untuk |
| --- | --- |
| 13 px | Teks tabel |
| 14 px | Teks isi |
| 20 px | Subjudul |
| 24 px | Judul halaman |

## Bentuk

- **Sudut**:
  - 6 px untuk tombol dan input;
  - 8 px untuk kartu dan modal;
  - bentuk pil hanya untuk label status (badge) kecil.
- **Bayangan**: hanya untuk modal dan menu dropdown, karena keduanya benar-benar mengambang di atas halaman. Kartu lain
  datar dengan garis `line`.
- **Ikon**: ikon bawaan Filament (Heroicons) dan Material di aplikasi, hanya bila menjelaskan fungsi. Tanpa emoji.

## Motif identitas

**Garis navy pendek (40 × 3 px) di atas judul halaman atau dokumen**, ditambah **penomoran bab dua digit** ("01",
"02") di dokumen dan video. Keduanya muncul di web admin, slip/cetakan, video, dan PDF, sehingga semua materi terasa satu
keluarga.

## Logo

Wordmark teks **Z-Guard** (IBM Plex Sans 600). Tidak ada ikon buatan. Logo resmi perusahaan penyewa dipasang lewat panel
pemilik.

## Tulisan

- Bahasa Indonesia baku yang singkat. Kalimat aktif.
- Tombol memakai kata kerja ("Setujui", "Unduh slip").
- Tanpa em dash, kata promosi ("canggih", "revolusioner", "seamless"), dan klaim sertifikasi yang tidak dimiliki.
- Angka di materi presentasi hanya dari data nyata, atau diberi tanda "contoh" atau "perkiraan".
