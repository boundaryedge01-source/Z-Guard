<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>QR titik patroli</title>
    <style>
        @page { margin: 14mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #111827; }
        .page { page-break-after: always; text-align: center; }
        .page:last-child { page-break-after: auto; }
        .bar { height: 4mm; background: {{ $brandColor }}; margin-bottom: 8mm; }
        .company { font-size: 11pt; color: #374151; letter-spacing: 0.3px; }
        .kicker { font-size: 12pt; font-weight: bold; color: {{ $brandColor }}; margin-top: 6mm; }
        .name { font-size: 30pt; font-weight: bold; margin-top: 2mm; line-height: 1.15; }
        .area { font-size: 13pt; color: #374151; margin-top: 2mm; }
        .qr { margin: 9mm auto 0; width: 130mm; height: 130mm; }
        .qr img { width: 130mm; height: 130mm; }
        .fallback { border: 2px solid #111827; padding: 20mm 6mm; font-family: DejaVu Sans Mono, monospace; font-size: 14pt; word-break: break-all; }
        .how { font-size: 11pt; color: #1f2937; margin: 8mm auto 0; width: 150mm; line-height: 1.5; }
        .foot { position: absolute; bottom: 0; left: 0; right: 0; font-size: 8.5pt; color: #6b7280; border-top: 1px solid #d1d5db; padding-top: 2mm; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page">
        <div class="bar"></div>
        <div class="company">{{ $companyName }}</div>
        <div class="kicker">Titik patroli{{ $page['order'] ? ' '.$page['order'] : '' }}</div>
        <div class="name">{{ $page['name'] }}</div>
        <div class="area">{{ $page['area'] }}</div>
        <div class="qr">
            @if ($page['qr'])
                <img src="{{ $page['qr'] }}" alt="QR {{ $page['name'] }}">
            @else
                <div class="fallback">{{ $page['fallback'] }}</div>
            @endif
        </div>
        <div class="how">Saat patroli, buka aplikasi lalu tekan <b>Pindai titik patroli</b>, arahkan kamera ke kode ini, dan ambil foto sekitar titik.</div>
        <div class="foot">Jangan dipindahkan atau difoto untuk dibagikan. Bila QR rusak atau hilang, minta admin mencetak ulang. Dicetak {{ $printedAt }}.</div>
    </div>
@endforeach
</body>
</html>
