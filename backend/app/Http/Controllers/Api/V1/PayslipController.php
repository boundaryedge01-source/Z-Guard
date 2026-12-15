<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Domain\Payroll\PayslipPdf;
use App\Http\Controllers\Controller;
use App\Http\Resources\PayslipResource;
use App\Models\Payslip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slip gaji milik pegawai yang login. Hanya slip dari periode yang sudah dirilis.
 */
class PayslipController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $payslips = Payslip::query()
            ->released()
            ->with('period')
            ->where('employee_id', $request->user()->employee_id)
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payslips.payroll_period_id')
            ->orderByDesc('payroll_periods.year')
            ->orderByDesc('payroll_periods.month')
            ->select('payslips.*')
            ->paginate(12);

        return PayslipResource::collection($payslips);
    }

    public function show(Request $request, int $id, AuditLogger $audit): PayslipResource
    {
        $payslip = $this->ownedOrFail($request, $id);
        $payslip->load('items');

        if ($payslip->viewed_at === null) {
            $payslip->forceFill(['viewed_at' => now()])->saveQuietly();
        }
        $audit->record('payslip.viewed', $payslip, ['period' => $payslip->period->code(), 'channel' => 'app']);

        return new PayslipResource($payslip);
    }

    public function pdf(Request $request, int $id, PayslipPdf $pdf, AuditLogger $audit): Response
    {
        $payslip = $this->ownedOrFail($request, $id);
        $audit->record('payslip.pdf', $payslip, ['period' => $payslip->period->code(), 'channel' => 'app']);

        return $pdf->download($payslip, PayslipPdf::filename($payslip));
    }

    private function ownedOrFail(Request $request, int $id): Payslip
    {
        return Payslip::query()
            ->released()
            ->with('period')
            ->where('employee_id', $request->user()->employee_id)
            ->findOrFail($id);
    }
}
