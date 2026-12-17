<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label aset</title>
    <style>
        @page { margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
        table { width: 100%; border-collapse: separate; border-spacing: 4mm; }
        td { width: 33%; border: 1px dashed #999; padding: 3mm; vertical-align: top; text-align: center; height: 52mm; }
        .company { font-size: 7pt; color: #555; text-transform: uppercase; letter-spacing: .5px; }
        .code { font-size: 12pt; font-weight: bold; font-family: DejaVu Sans Mono, monospace; margin-top: 1mm; }
        .name { font-size: 8pt; margin-top: 1mm; }
        img { width: 30mm; height: 30mm; }
        .noqr { border: 2px solid #111; padding: 8mm 2mm; font-family: DejaVu Sans Mono, monospace; font-size: 14pt; font-weight: bold; }
    </style>
</head>
<body>
<table>
    @foreach (array_chunk($labels, 3) as $row)
        <tr>
            @foreach ($row as $label)
                <td>
                    <div class="company">{{ $companyName }}</div>
                    @if ($label['qr'])
                        <img src="{{ $label['qr'] }}" alt="QR {{ $label['code'] }}">
                    @else
                        <div class="noqr">{{ $label['code'] }}</div>
                    @endif
                    <div class="code">{{ $label['code'] }}</div>
                    <div class="name">{{ \Illuminate\Support\Str::limit($label['name'], 60) }}</div>
                </td>
            @endforeach
            @for ($i = count($row); $i < 3; $i++)
                <td style="border: none;"></td>
            @endfor
        </tr>
    @endforeach
</table>
</body>
</html>
