# Template perjanjian layanan dan pemrosesan data Z-Guard

> **Ini template, bukan nasihat hukum.** Minta notaris atau konsultan hukum meninjau dan menyesuaikannya sebelum
> ditandatangani. Isi semua bagian bertanda `[...]`. Pasal 6 sampai 9 menyangkut UU Nomor 27 Tahun 2022 tentang
> Pelindungan Data Pribadi (UU PDP); jangan dihapus tanpa saran ahli hukum.

---

**PERJANJIAN BERLANGGANAN SISTEM KEPEGAWAIAN Z-GUARD**
Nomor: `[NOMOR]`

Pada hari `[HARI]`, tanggal `[TANGGAL]`, yang bertanda tangan di bawah ini:

1. `[NAMA PENGELOLA / NAMA USAHA]`, beralamat di `[ALAMAT]`, dalam hal ini diwakili oleh `[NAMA, JABATAN]`,
   selanjutnya disebut **Pengelola**.
2. `[NAMA PERUSAHAAN KLIEN]`, beralamat di `[ALAMAT]`, dalam hal ini diwakili oleh `[NAMA, JABATAN]`,
   selanjutnya disebut **Klien**.

Para pihak sepakat mengikatkan diri dalam perjanjian ini dengan ketentuan berikut.

## Pasal 1. Layanan

1. Pengelola menyediakan sistem Z-Guard untuk Klien, yang terdiri dari web admin, aplikasi Android untuk pegawai, dan
   server tempat keduanya berjalan.
2. Modul yang termasuk: absensi dengan selfie dan GPS, pengajuan izin, cuti, lembur, koreksi absensi, dan resign,
   penggajian dan slip gaji, kasbon, pembukuan, pengeluaran, serta aset. `[Coret modul yang tidak termasuk.]`
3. Klien mendapat alamat web `[KODE].[DOMAIN-PENGELOLA]` `[atau domain milik Klien]` dan aplikasi Android dengan nama
   dan logo Klien.

## Pasal 2. Masa berlaku dan biaya

1. Perjanjian berlaku `[12 bulan]` sejak `[TANGGAL MULAI]` dan diperpanjang otomatis untuk masa yang sama, kecuali salah
   satu pihak memberi tahu secara tertulis paling lambat `[30 hari]` sebelum masa berakhir.
2. Biaya berlangganan sebesar `[Rp ...]` per `[bulan / pegawai per bulan]`, dibayar paling lambat tanggal `[...]` setiap
   bulan ke rekening `[...]`. Biaya pemasangan awal `[Rp ... / tidak ada]`.
3. Bila pembayaran terlambat lebih dari `[30 hari]`, Pengelola boleh menonaktifkan akses setelah memberi peringatan
   tertulis. Data Klien tidak dihapus selama penonaktifan.

## Pasal 3. Ketersediaan dan dukungan

1. Pengelola berusaha menjaga sistem dapat diakses setiap saat, kecuali saat pemeliharaan terjadwal, yang diberitahukan
   paling lambat `[1 hari]` sebelumnya dan dilakukan di luar jam kerja bila memungkinkan.
2. Gangguan dilaporkan ke `[NOMOR WHATSAPP / EMAIL]`. Pengelola menanggapi paling lambat `[4 jam kerja]`.
3. Pengelola tidak bertanggung jawab atas gangguan karena keadaan kahar, gangguan penyedia internet atau pusat data,
   atau kesalahan penggunaan oleh Klien.

## Pasal 4. Kewajiban Klien

1. Menjaga kerahasiaan akun admin dan memastikan setiap admin memakai verifikasi dua langkah.
2. Memberikan hak akses sesuai tugas masing-masing admin.
3. Memastikan data yang dimasukkan benar dan pegawai sudah diberi tahu tentang pengumpulan datanya, termasuk lokasi dan
   foto saat absen, sesuai Pasal 6.
4. Memeriksa hasil hitung gaji, BPJS, dan PPh 21 sebelum dibayarkan. Sistem membantu menghitung, sedangkan keputusan
   pembayaran dan pelaporan pajak tetap tanggung jawab Klien.

## Pasal 5. Kepemilikan data

1. Seluruh data yang dimasukkan Klien dan pegawainya adalah **milik Klien**.
2. Pengelola tidak menjual, membagikan, atau memakai data Klien untuk keperluan lain di luar perjanjian ini.
3. Hak cipta perangkat lunak Z-Guard tetap milik `[Pengelola / pemilik hak cipta]`. Klien mendapat hak pakai selama
   perjanjian berlaku.

## Pasal 6. Pemrosesan data pribadi

1. Dalam istilah UU PDP, Klien adalah **pengendali data pribadi** dan Pengelola adalah **prosesor data pribadi**.
2. Pengelola memproses data pribadi pegawai Klien hanya untuk menjalankan layanan dalam Pasal 1 dan atas instruksi Klien.
3. Data disimpan di server yang berlokasi di `[NEGARA / KOTA PUSAT DATA]`.
4. Klien bertanggung jawab memiliki dasar pemrosesan yang sah dan memberi tahu pegawai. Halaman kebijakan privasi
   tersedia di `https://[KODE].[DOMAIN-PENGELOLA]/kebijakan-privasi`.

## Pasal 7. Pengamanan

Pengelola menjaga langkah pengamanan berikut selama perjanjian berlaku:

1. database terpisah untuk setiap perusahaan;
2. enkripsi AES-256-GCM untuk data pribadi (NIK, NPWP, BPJS, rekening, gaji, alamat, nomor HP, koordinat GPS), foto,
   dan lampiran, dengan kunci yang disimpan terpisah dari backup;
3. password tersimpan sebagai hash Argon2id, dan verifikasi dua langkah wajib untuk admin;
4. koneksi HTTPS;
5. pembatasan percobaan login;
6. log audit yang tidak bisa diubah diam-diam;
7. backup harian, dengan salinan di luar server.

Z-Guard belum memiliki sertifikasi keamanan pihak ketiga (misalnya ISO 27001). Klien boleh meminta penjelasan teknis
pengamanan kapan saja.

## Pasal 8. Kegagalan pelindungan data

1. Bila terjadi kegagalan pelindungan data pribadi, Pengelola memberi tahu Klien secara tertulis paling lambat
   `[1 × 24 jam]` sejak mengetahuinya. Pemberitahuan memuat data yang terdampak, waktu dan cara kejadian, serta langkah
   penanganan.
2. Klien memberi tahu pegawai yang terdampak dan lembaga yang berwenang paling lambat 3 × 24 jam, sesuai UU PDP.
   Pengelola membantu menyiapkan informasinya.

## Pasal 9. Berakhirnya perjanjian

1. Dalam `[30 hari]` sejak perjanjian berakhir, Pengelola menyerahkan salinan seluruh data Klien dalam format yang bisa
   dibaca (ekspor Excel dan PDF, serta salinan database bila diminta).
2. Setelah Klien mengonfirmasi data diterima, atau paling lambat `[60 hari]` sejak perjanjian berakhir, Pengelola
   menghapus data Klien dari server dan backup, lalu memberikan berita acara penghapusan.

## Pasal 10. Batas tanggung jawab

Tanggung jawab Pengelola atas kerugian yang timbul dari perjanjian ini paling banyak sebesar biaya berlangganan yang
dibayar Klien dalam `[3 bulan]` terakhir, kecuali kerugian karena kesengajaan atau kelalaian berat Pengelola.

## Pasal 11. Penyelesaian perselisihan

Perselisihan diselesaikan secara musyawarah. Bila tidak tercapai dalam `[30 hari]`, para pihak memilih penyelesaian
melalui Pengadilan Negeri `[KOTA]`.

---

Dibuat dalam dua rangkap bermeterai cukup, masing-masing berkekuatan hukum sama.

| Pengelola | Klien |
| --- | --- |
| `[NAMA]` | `[NAMA]` |
| `[JABATAN]` | `[JABATAN]` |
