<?php

namespace App\Domain\Payroll;

use App\Models\Payslip;
use App\Models\Setting;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slip gaji PDF (dompdf), dibuat saat diminta dan tidak disimpan ke disk.
 */
class PayslipPdf
{
    /**
     * @param  Collection<int, Payslip>|Payslip  $payslips
     */
    public function download(Collection|Payslip $payslips, string $filename): Response
    {
        $payslips = $payslips instanceof Payslip ? new EloquentCollection([$payslips]) : $payslips;
        $payslips->loadMissing(['items', 'period', 'employee.position', 'employee.department']);
        $tenant = tenant();

        $pdf = Pdf::loadView('payroll.payslip', [
            'payslips' => $payslips,
            'companyName' => Setting::get('company_name', $tenant instanceof Tenant ? $tenant->name : config('app.name')),
            'brandName' => $tenant instanceof Tenant ? $tenant->brandName() : config('app.name'),
        ])->setPaper('a4');

        return $pdf->download($filename)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function filename(Payslip $payslip): string
    {
        return sprintf('slip-gaji-%s-%s.pdf', $payslip->period->code(), $payslip->employee?->nip ?? $payslip->employee_id);
    }
}
