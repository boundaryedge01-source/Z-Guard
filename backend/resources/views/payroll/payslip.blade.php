@php
    use App\Enums\SalaryComponentType;
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111827; }
        .page-break { page-break-after: always; }
        .head { border-bottom: 2px solid #111827; padding-bottom: 6px; margin-bottom: 10px; }
        .company { font-size: 15px; font-weight: bold; }
        .muted { color: #6b7280; }
        h1 { font-size: 13px; margin: 10px 0 2px; text-transform: uppercase; letter-spacing: .4px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 2px 0; vertical-align: top; }
        .info td.label { width: 22%; color: #374151; }
        .cols td.col { width: 50%; vertical-align: top; padding-right: 8px; }
        .lines th { text-align: left; border-bottom: 1px solid #9ca3af; padding: 4px 0; font-size: 10px; text-transform: uppercase; color: #374151; }
        .lines td { padding: 3px 0; border-bottom: 1px dotted #d1d5db; vertical-align: top; }
        .lines td.amount, .lines th.amount { text-align: right; white-space: nowrap; }
        .lines .note { color: #6b7280; font-size: 9px; }
        .lines tr.total td { font-weight: bold; border-top: 1px solid #111827; border-bottom: 0; }
        .net { margin-top: 12px; border: 1.5px solid #111827; padding: 8px 10px; font-size: 13px; font-weight: bold; }
        .net span { float: right; }
        .company-paid { margin-top: 12px; }
        .footer { margin-top: 18px; font-size: 9px; color: #6b7280; }
        .warning { margin-top: 8px; color: #92400e; font-size: 9.5px; }
    </style>
</head>
<body>
@foreach ($payslips as $payslip)
    @php
        $employee = $payslip->employee;
        $earnings = $payslip->items->where('type', SalaryComponentType::Earning);
        $deductions = $payslip->items->where('type', SalaryComponentType::Deduction);
        $company = $payslip->items->where('type', SalaryComponentType::Company);
        $snapshot = $payslip->snapshot ?? [];
    @endphp
    <div class="head">
        <div class="company">{{ $companyName }}</div>
        @if ($brandName !== $companyName)<div class="muted">{{ $brandName }}</div>@endif
    </div>
    <h1>Slip Gaji {{ $payslip->period->label() }}</h1>
    <div class="muted" style="margin-bottom:8px">Periode {{ $payslip->period->start_date->locale('id')->translatedFormat('j F Y') }} s/d {{ $payslip->period->end_date->locale('id')->translatedFormat('j F Y') }}</div>

    <table class="info">
        <tr><td class="label">NIP</td><td>: {{ $employee?->nip }}</td><td class="label">Jabatan</td><td>: {{ $snapshot['employee']['position'] ?? $employee?->position?->name ?? '-' }}</td></tr>
        <tr><td class="label">Nama</td><td>: {{ $employee?->name }}</td><td class="label">Divisi</td><td>: {{ $employee?->department?->name ?? '-' }}</td></tr>
        <tr><td class="label">Status PTKP</td><td>: {{ $snapshot['ptkp_status'] ?? '-' }}</td><td class="label">Hari kerja / hadir</td><td>: {{ $snapshot['working_days'] ?? '-' }} / {{ $snapshot['days_present'] ?? '-' }} hari</td></tr>
    </table>

    <table class="cols" style="margin-top:10px">
        <tr>
            <td class="col">
                <table class="lines">
                    <tr><th>Pendapatan</th><th class="amount">Rp</th></tr>
                    @foreach ($earnings as $item)
                        <tr><td>{{ $item->name }}@if ($item->quantity_label)<div class="note">{{ $item->quantity_label }}</div>@endif</td><td class="amount">{{ Money::format($item->amount, false) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total pendapatan</td><td class="amount">{{ Money::format($payslip->gross, false) }}</td></tr>
                </table>
            </td>
            <td class="col">
                <table class="lines">
                    <tr><th>Potongan</th><th class="amount">Rp</th></tr>
                    @foreach ($deductions as $item)
                        <tr><td>{{ $item->name }}@if ($item->quantity_label)<div class="note">{{ $item->quantity_label }}</div>@endif</td><td class="amount">{{ Money::format($item->amount, false) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total potongan</td><td class="amount">{{ Money::format($payslip->deductions, false) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="net">Gaji diterima <span>{{ Money::format($payslip->net) }}</span></div>

    @if ($company->isNotEmpty())
        <table class="lines company-paid">
            <tr><th>Iuran ditanggung perusahaan (tidak dipotong dari gaji)</th><th class="amount">Rp</th></tr>
            @foreach ($company as $item)
                <tr><td>{{ $item->name }}<div class="note">{{ $item->quantity_label }}</div></td><td class="amount">{{ Money::format($item->amount, false) }}</td></tr>
            @endforeach
        </table>
    @endif

    <div class="footer">
        Dokumen ini dibuat otomatis oleh sistem dan sah tanpa tanda tangan. Bersifat rahasia, hanya untuk pegawai yang bersangkutan.
        Dicetak {{ now()->locale('id')->translatedFormat('j F Y H:i') }}.
    </div>
    @if (! $loop->last)<div class="page-break"></div>@endif
@endforeach
</body>
</html>
