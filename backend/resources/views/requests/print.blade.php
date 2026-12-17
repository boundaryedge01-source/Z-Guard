@php
    use App\Enums\ApprovalStepStatus;
    use App\Enums\RequestType;

    $titles = [
        RequestType::Leave->value => 'Formulir Permohonan Izin / Cuti',
        RequestType::Overtime->value => 'Formulir Pengajuan Lembur',
        RequestType::Resignation->value => 'Surat Pengunduran Diri',
        RequestType::AttendanceCorrection->value => 'Formulir Koreksi Absensi',
        RequestType::Loan->value => 'Formulir Pengajuan Kasbon',
    ];
    $prefixes = [
        RequestType::Leave->value => 'IZN',
        RequestType::Overtime->value => 'LBR',
        RequestType::Resignation->value => 'RSG',
        RequestType::AttendanceCorrection->value => 'KRS',
        RequestType::Loan->value => 'KSB',
    ];
    $employee = $request->employee;
    $number = sprintf('%s/%s/%05d', $prefixes[$type->value], $request->created_at->format('Y'), $request->id);
    $signers = $request->approvalSteps->filter(fn ($step) => $step->status === ApprovalStepStatus::Approved);
    $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('j F Y') : '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $titles[$type->value] }} - {{ $employee->name }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/plex/plex.css') }}">
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif; font-size: 12.5px; color: #111827; margin: 0; background: #f3f4f6; }
        .sheet { background: #fff; max-width: 210mm; margin: 24px auto; padding: 18mm 16mm; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .letterhead { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #1f3a5f; padding-bottom: 10px; }
        .letterhead img { height: 54px; width: auto; }
        .letterhead .company { font-size: 18px; font-weight: 700; color: #1f3a5f; }
        .letterhead .brand { color: #4b5563; font-size: 12px; }
        h1 { text-align: center; font-size: 18px; font-weight: 600; margin: 22px 0 2px; }
        .number { text-align: center; color: #4b5563; margin-bottom: 18px; }
        h2 { font-size: 13px; font-weight: 600; margin: 18px 0 6px; color: #1f3a5f; }
        table { width: 100%; border-collapse: collapse; }
        .fields td { padding: 4px 0; vertical-align: top; }
        .fields td:first-child { width: 34%; color: #374151; }
        .fields td:nth-child(2) { width: 2%; }
        .grid th, .grid td { border: 1px solid #9ca3af; padding: 6px 8px; text-align: left; vertical-align: top; }
        .grid th { background: #f3f4f6; font-weight: 600; }
        .reason { border: 1px solid #d1d5db; border-radius: 4px; padding: 8px 10px; min-height: 48px; white-space: pre-line; }
        .status { display: inline-block; padding: 1px 8px; border-radius: 999px; font-weight: 600; font-size: 11.5px; border: 1px solid currentColor; }
        .status-approved { color: #047857; } .status-rejected { color: #b91c1c; } .status-pending { color: #b45309; } .status-cancelled { color: #6b7280; }
        .signatures { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 26px; }
        .signature { flex: 1 1 150px; text-align: center; }
        .signature .role { color: #374151; min-height: 32px; }
        .signature .mark { height: 64px; display: flex; align-items: center; justify-content: center; color: #047857; font-size: 11px; }
        .signature .name { border-top: 1px solid #111827; padding-top: 4px; font-weight: 600; }
        .footer { margin-top: 26px; color: #6b7280; font-size: 11px; }
        .toolbar { max-width: 210mm; margin: 16px auto 0; text-align: right; }
        .toolbar button { background: #1f3a5f; color: #fff; border: 0; border-radius: 6px; padding: 10px 18px; font-size: 13px; cursor: pointer; }
        .toolbar button:hover { background: #152a45; }
        .toolbar button:focus-visible { outline: 2px solid #1f3a5f; outline-offset: 2px; }
        @media print {
            body { background: #fff; }
            .sheet { box-shadow: none; margin: 0; padding: 0; max-width: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
<div class="sheet">
    <div class="letterhead">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" alt="{{ $brandName }}">
        @endif
        <div>
            <div class="company">{{ $companyName }}</div>
            @if ($brandName !== $companyName)
                <div class="brand">{{ $brandName }}</div>
            @endif
        </div>
    </div>

    <h1>{{ $titles[$type->value] }}</h1>
    <div class="number">No. {{ $number }}</div>

    <h2>Data pegawai</h2>
    <table class="fields">
        <tr><td>NIP</td><td>:</td><td>{{ $employee->nip }}</td></tr>
        <tr><td>Nama</td><td>:</td><td>{{ $employee->name }}</td></tr>
        <tr><td>Jabatan</td><td>:</td><td>{{ $employee->position?->name ?? '-' }}</td></tr>
        <tr><td>Divisi</td><td>:</td><td>{{ $employee->department?->name ?? '-' }}</td></tr>
        <tr><td>Cabang</td><td>:</td><td>{{ $employee->branch?->name ?? '-' }}</td></tr>
    </table>

    <h2>Rincian pengajuan</h2>
    <table class="fields">
        @switch($type)
            @case(RequestType::Leave)
                <tr><td>Jenis</td><td>:</td><td>{{ $request->leaveType->name }}{{ $request->leaveType->deducts_salary ? ' (potong gaji)' : '' }}</td></tr>
                <tr><td>Tanggal</td><td>:</td><td>{{ $fmt($request->start_date) }} s/d {{ $fmt($request->end_date) }}</td></tr>
                <tr><td>Jumlah hari</td><td>:</td><td>{{ $request->days }} hari</td></tr>
                @break
            @case(RequestType::Overtime)
                <tr><td>Tanggal</td><td>:</td><td>{{ $fmt($request->work_date) }} ({{ $request->day_type->label() }})</td></tr>
                <tr><td>Jam</td><td>:</td><td>{{ $request->start_at->format('H:i') }} - {{ $request->end_at->format('H:i') }}{{ $request->end_at->isSameDay($request->start_at) ? '' : ' (hari berikutnya)' }}</td></tr>
                <tr><td>Durasi</td><td>:</td><td>{{ $request->hoursLabel() }} jam</td></tr>
                <tr><td>Rincian pengali</td><td>:</td><td>
                    @foreach ($multipliers as $row)
                        {{ rtrim(rtrim(number_format($row['hours'], 2, ',', ''), '0'), ',') }} jam x {{ rtrim(rtrim(number_format($row['multiplier'], 1, ',', ''), '0'), ',') }}@if (! $loop->last); @endif
                    @endforeach
                </td></tr>
                @break
            @case(RequestType::Resignation)
                <tr><td>Hari kerja terakhir</td><td>:</td><td>{{ $fmt($request->last_working_date) }}</td></tr>
                <tr><td>Tanggal pengajuan</td><td>:</td><td>{{ $fmt($request->created_at) }}</td></tr>
                @break
            @case(RequestType::AttendanceCorrection)
                <tr><td>Tanggal absensi</td><td>:</td><td>{{ $fmt($request->work_date) }}</td></tr>
                <tr><td>Shift</td><td>:</td><td>{{ $request->shift?->label ?? '-' }}</td></tr>
                <tr><td>Status yang diajukan</td><td>:</td><td>{{ $request->requested_status->label() }}</td></tr>
                <tr><td>Jam masuk / pulang</td><td>:</td><td>{{ $request->requested_check_in ? substr($request->requested_check_in, 0, 5) : '-' }} / {{ $request->requested_check_out ? substr($request->requested_check_out, 0, 5) : '-' }}</td></tr>
                @break
            @case(RequestType::Loan)
                <tr><td>Nominal</td><td>:</td><td>{{ \App\Support\Money::format($request->amount) }}</td></tr>
                <tr><td>Lama cicilan</td><td>:</td><td>{{ $request->tenor_months }} bulan, dipotong dari gaji</td></tr>
                @foreach ($request->installments as $installment)
                    <tr><td>Cicilan {{ $installment->sequence }}</td><td>:</td><td>{{ \Carbon\CarbonImmutable::createFromFormat('Y-m', $installment->period)->locale('id')->translatedFormat('F Y') }} &mdash; {{ \App\Support\Money::format($installment->amount) }}</td></tr>
                @endforeach
                @break
            @case(RequestType::Expenditure)
                <tr><td>Jenis / kategori</td><td>:</td><td>{{ $request->kind->label() }} &mdash; {{ $request->category?->name }}</td></tr>
                <tr><td>Vendor</td><td>:</td><td>{{ $request->vendor ?? '-' }}</td></tr>
                @foreach ($request->items ?? [] as $item)
                    <tr><td>{{ $loop->first ? 'Barang/jasa' : '' }}</td><td>{{ $loop->first ? ':' : '' }}</td><td>{{ $item['name'] }} &mdash; {{ $item['qty'] }} x {{ \App\Support\Money::format($item['price']) }}</td></tr>
                @endforeach
                <tr><td>Total diajukan</td><td>:</td><td>{{ \App\Support\Money::format($request->amount) }}</td></tr>
                @if ($request->actual_amount !== null)
                    <tr><td>Realisasi</td><td>:</td><td>{{ \App\Support\Money::format($request->actual_amount) }} ({{ $request->realized_on?->format('d/m/Y') }}, {{ $request->journal?->number }})</td></tr>
                @endif
                @break
        @endswitch
        <tr><td>Status</td><td>:</td><td><span class="status status-{{ $request->status->value }}">{{ $request->status->label() }}</span></td></tr>
    </table>

    <h2>{{ match ($type) { RequestType::Overtime => 'Uraian pekerjaan', RequestType::Expenditure => 'Keperluan', default => 'Alasan' } }}</h2>
    <div class="reason">{{ $request->reason }}</div>

    <h2>Riwayat persetujuan</h2>
    <table class="grid">
        <thead><tr><th style="width:5%">#</th><th>Tahap</th><th>Diproses oleh</th><th>Status</th><th>Waktu</th><th>Catatan</th></tr></thead>
        <tbody>
        @foreach ($request->approvalSteps as $step)
            <tr>
                <td>{{ $step->sequence }}</td>
                <td>{{ $step->label }}</td>
                <td>{{ $step->actor?->name ?? '-' }}{{ $step->is_override ? ' (override)' : '' }}</td>
                <td>{{ $step->status->label() }}</td>
                <td>{{ $step->acted_at ? $step->acted_at->format('d-m-Y H:i') : '-' }}</td>
                <td>{{ $step->note ?? '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div class="signature">
            <div class="role">Pemohon</div>
            <div class="mark">Diajukan {{ $request->created_at->format('d-m-Y H:i') }}</div>
            <div class="name">{{ $employee->name }}</div>
        </div>
        @foreach ($signers as $step)
            <div class="signature">
                <div class="role">{{ $step->label }}</div>
                <div class="mark">Disetujui elektronik<br>{{ $step->acted_at?->format('d-m-Y H:i') }}</div>
                <div class="name">{{ $step->actor?->name ?? '-' }}</div>
            </div>
        @endforeach
    </div>

    <div class="footer">Dokumen ini dibuat dari sistem {{ $brandName }} pada {{ now()->locale('id')->translatedFormat('j F Y H:i') }}. Persetujuan tercatat secara elektronik.</div>
</div>
</body>
</html>
