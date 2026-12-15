<?php

namespace App\Http\Controllers;

use App\Domain\Audit\AuditLogger;
use App\Domain\Payroll\PayslipPdf;
use App\Models\Payslip;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slip gaji PDF untuk web admin (Admin Payroll).
 */
class PayslipDocumentController extends Controller
{
    public function __invoke(Request $request, Payslip $payslip, PayslipPdf $pdf): Response
    {
        abort_unless($request->user()->can('view', $payslip), 403);
        app(AuditLogger::class)->record('payslip.pdf', $payslip, ['period' => $payslip->period->code(), 'channel' => 'web']);

        return $pdf->download($payslip, PayslipPdf::filename($payslip));
    }
}
