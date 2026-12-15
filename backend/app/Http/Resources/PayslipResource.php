<?php

namespace App\Http\Resources;

use App\Models\Payslip;
use App\Models\PayslipItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Slip gaji untuk aplikasi pegawai. Rincian baris hanya dikirim pada halaman detail.
 *
 * @property-read Payslip $resource
 */
class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payslip = $this->resource;
        $period = $payslip->period;

        return [
            'id' => $payslip->id,
            'period' => [
                'code' => $period->code(),
                'label' => $period->label(),
                'year' => $period->year,
                'month' => $period->month,
                'start_date' => $period->start_date->toDateString(),
                'end_date' => $period->end_date->toDateString(),
            ],
            'gross' => (int) $payslip->gross,
            'deductions' => (int) $payslip->deductions,
            'net' => (int) $payslip->net,
            'released_at' => $period->released_at?->toIso8601String(),
            'viewed_at' => $payslip->viewed_at?->toIso8601String(),
            'pdf_url' => route('api.v1.payslips.pdf', $payslip->id),
            $this->mergeWhen($payslip->relationLoaded('items'), fn (): array => [
                'pph21' => (int) $payslip->pph21,
                'bpjs_employee' => (int) $payslip->bpjs_employee,
                'bpjs_company' => (int) $payslip->bpjs_company,
                'items' => $payslip->items->map(fn (PayslipItem $item): array => [
                    'code' => $item->code,
                    'name' => $item->name,
                    'type' => $item->type->value,
                    'type_label' => $item->type->label(),
                    'quantity_label' => $item->quantity_label,
                    'amount' => (int) $item->amount,
                ])->values(),
                'warnings' => $payslip->warnings(),
            ]),
        ];
    }
}
