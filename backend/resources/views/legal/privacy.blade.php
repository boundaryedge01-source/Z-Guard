@php
    $operator = config('zguard.operator.name');
    $email = config('zguard.operator.email');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kebijakan privasi Z-Guard</title>
    <link rel="stylesheet" href="{{ asset('fonts/plex/plex.css') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif; font-size: 16px; line-height: 1.65; color: #0f172a; background: #f8fafc; }
        header, main, footer { max-width: 760px; margin: 0 auto; padding: 0 20px; }
        header { padding-top: 32px; font-weight: 600; color: #1f3a5f; }
        main { padding-top: 40px; padding-bottom: 40px; }
        main::before { content: ''; display: block; width: 40px; height: 3px; background: #1f3a5f; margin-bottom: 16px; }
        h1 { font-size: 30px; line-height: 1.2; font-weight: 600; letter-spacing: -0.01em; margin: 0 0 8px; }
        h2 { font-size: 19px; font-weight: 600; margin: 36px 0 8px; }
        p, ul { margin: 0 0 12px; }
        ul { padding-left: 20px; }
        li { margin-bottom: 6px; }
        .meta { color: #475569; font-size: 14px; margin-bottom: 28px; }
        table { width: 100%; border-collapse: collapse; font-size: 15px; margin: 8px 0 16px; background: #fff; box-shadow: 0 0 0 1px #e2e8f0; border-radius: 6px; overflow: hidden; }
        th, td { text-align: left; vertical-align: top; padding: 10px 12px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f1f5f9; font-weight: 600; color: #334155; }
        tr:last-child td { border-bottom: 0; }
        a { color: #1f3a5f; text-underline-offset: 2px; }
        a:hover { color: #152a45; }
        a:focus-visible { outline: 2px solid #1f3a5f; outline-offset: 2px; }
        footer { padding-bottom: 40px; color: #475569; font-size: 14px; border-top: 1px solid #e2e8f0; padding-top: 16px; }
        @media (max-width: 480px) {
            h1 { font-size: 25px; }
            th, td { padding: 8px; font-size: 14px; }
        }
    </style>
</head>
<body>
<header>Z-Guard</header>
<main>
    <h1>Kebijakan privasi</h1>
    <p class="meta">Berlaku untuk aplikasi Android dan web admin Z-Guard. Versi 1.0, Desember 2026.</p>

    <p>Z-Guard adalah sistem kepegawaian yang dipakai perusahaan tempat Anda bekerja untuk mencatat absensi, pengajuan,
        dan penggajian. Halaman ini menjelaskan data apa yang disimpan, untuk apa, bagaimana dijaga, dan apa hak Anda.</p>

    <h2>Siapa yang bertanggung jawab</h2>
    <p>Perusahaan tempat Anda bekerja menentukan data apa yang dicatat dan untuk apa. Dalam istilah UU Nomor 27 Tahun 2022
        tentang Pelindungan Data Pribadi, perusahaan itu adalah <strong>pengendali data</strong>.</p>
    <p>{{ $operator }} menjalankan server Z-Guard atas nama perusahaan tersebut dan berperan sebagai <strong>prosesor
        data</strong>. Pengelola hanya memproses data sesuai perjanjian dengan perusahaan dan tidak memakainya untuk
        keperluan lain.</p>

    <h2>Data yang disimpan</h2>
    <table>
        <thead><tr><th>Data</th><th>Untuk apa</th></tr></thead>
        <tbody>
        <tr><td>Nama, NIP, jabatan, departemen, area tugas, atasan</td><td>Mengenali pegawai dan menentukan siapa yang menyetujui pengajuan</td></tr>
        <tr><td>NIK, NPWP, nomor BPJS, tanggal lahir, nomor HP, alamat, kontak darurat</td><td>Administrasi kepegawaian, BPJS, dan pajak</td></tr>
        <tr><td>Nomor dan nama rekening, komponen gaji, slip gaji, kasbon</td><td>Penggajian</td></tr>
        <tr><td>Foto selfie, koordinat GPS, jam, dan jenis HP saat absen</td><td>Bukti kehadiran di lokasi tugas</td></tr>
        <tr><td>Isi pengajuan (izin, cuti, lembur, koreksi absen, resign, pengeluaran) dan lampirannya</td><td>Proses persetujuan</td></tr>
        <tr><td>Catatan login dan perubahan data</td><td>Keamanan dan pemeriksaan (log audit)</td></tr>
        </tbody>
    </table>
    <p>Aplikasi hanya membaca lokasi dan membuka kamera saat Anda menekan tombol absen. Lokasi Anda tidak dilacak di luar
        itu.</p>

    <h2>Cara data dijaga</h2>
    <ul>
        <li>Setiap perusahaan memakai database sendiri yang terpisah dari perusahaan lain.</li>
        <li>NIK, NPWP, nomor BPJS, nomor HP, alamat, rekening, nominal gaji, koordinat GPS, alasan pengajuan, foto, dan
            lampiran disimpan terenkripsi (AES-256-GCM).</li>
        <li>Password disimpan sebagai hash Argon2id, sehingga tidak bisa dibaca siapa pun, termasuk admin.</li>
        <li>Akun web admin wajib memakai verifikasi dua langkah.</li>
        <li>Setiap admin hanya bisa membuka data sesuai perannya. Pegawai hanya bisa membuka slip gajinya sendiri.</li>
        <li>Koneksi antara HP atau browser dan server memakai HTTPS.</li>
        <li>Foto dan lampiran tidak punya alamat publik dan hanya dibuka lewat tautan sementara yang berlaku 10 menit.</li>
    </ul>

    <h2>Siapa yang bisa melihat data Anda</h2>
    <p>Hanya akun di perusahaan Anda yang diberi hak, misalnya HRD, bagian penggajian, keuangan, atasan langsung, dan
        direksi, sesuai perannya. Data tidak dijual dan tidak dibagikan ke pihak lain, kecuali diwajibkan oleh hukum.</p>

    <h2>Berapa lama data disimpan</h2>
    <p>Data disimpan selama perusahaan Anda memakai Z-Guard, mengikuti kebijakan arsip kepegawaian perusahaan.
        Salinan cadangan dibuat setiap hari dan dihapus otomatis setelah masa simpannya habis. Bila perusahaan berhenti
        memakai Z-Guard, data diserahkan kembali ke perusahaan lalu dihapus dari server sesuai perjanjian.</p>

    <h2>Hak Anda</h2>
    <p>Anda berhak meminta salinan data Anda, meminta data yang salah diperbaiki, dan meminta data dihapus bila tidak
        lagi diperlukan dan tidak wajib disimpan menurut aturan ketenagakerjaan atau pajak. Ajukan permintaan ke HRD
        perusahaan Anda, karena perusahaan yang memutuskan. Data absensi yang keliru bisa diperbaiki lewat menu
        Koreksi Absensi di aplikasi.</p>

    <h2>Bila terjadi kebocoran</h2>
    <p>Bila terjadi kegagalan pelindungan data, pengelola memberi tahu perusahaan Anda, dan perusahaan memberi tahu
        pegawai yang terdampak, paling lambat 3 × 24 jam sesuai UU Pelindungan Data Pribadi.</p>

    <h2>Kontak</h2>
    <p>Untuk pertanyaan tentang data Anda, hubungi HRD perusahaan Anda lebih dulu.
        @if ($email)
            Pertanyaan tentang server dan keamanan sistem bisa dikirim ke {{ $operator }} di
            <a href="mailto:{{ $email }}">{{ $email }}</a>.
        @else
            Pertanyaan tentang server dan keamanan sistem bisa disampaikan ke {{ $operator }} melalui HRD perusahaan Anda.
        @endif
    </p>
</main>
<footer>Perubahan kebijakan ini akan diumumkan di halaman ini dengan nomor versi baru.</footer>
</body>
</html>
