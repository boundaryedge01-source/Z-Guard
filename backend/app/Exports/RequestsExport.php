<?php

namespace App\Exports;

use App\Domain\Approvals\Approvable;
use App\Models\ApprovalStep;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\OvertimeRequest;
use App\Models\Resignation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Rekap pengajuan (semua jenis) sesuai filter tabel admin.
 *
 * @implements WithMapping<Model>
 */
class RequestsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @param  Builder<Model>  $query
     */
    public function __construct(private readonly Builder $query) {}

    /**
     * @return Builder<Model>
     */
    public function query(): Builder
    {
        return $this->query->with(['employee.department', 'employee.position', 'approvalSteps.actor']);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'No', 'Jenis', 'NIP', 'Nama', 'Divisi', 'Jabatan', 'Ringkasan', 'Tanggal mulai', 'Tanggal selesai',
            'Hari / jam', 'Keterangan', 'Alasan', 'Status', 'Disetujui oleh', 'Diajukan', 'Diputuskan',
        ];
    }

    /**
     * @param  Model&Approvable  $request
     * @return list<mixed>
     */
    public function map($request): array
    {
        [$start, $end, $amount, $extra] = match (true) {
            $request instanceof LeaveRequest => [$request->start_date->toDateString(), $request->end_date->toDateString(), $request->days.' hari', $request->leaveType?->name.($request->leaveType?->deducts_salary ? ' (potong gaji)' : '')],
            $request instanceof OvertimeRequest => [$request->start_at->format('Y-m-d H:i'), $request->end_at->format('Y-m-d H:i'), $request->hoursLabel().' jam', $request->day_type->label()],
            $request instanceof Resignation => [$request->last_working_date->toDateString(), null, null, $request->applied_at ? 'Sudah dinonaktifkan' : null],
            $request instanceof AttendanceCorrection => [$request->work_date->toDateString(), null, null, $request->requested_status->label()],
            $request instanceof Loan => [null, null, Money::format($request->amount), $request->tenor_months.' bulan'],
            default => [null, null, null, null],
        };

        return [
            $request->getKey(),
            $request->requestType()->label(),
            $request->employee?->nip,
            $request->employee?->name,
            $request->employee?->department?->code,
            $request->employee?->position?->name,
            $request->summary(),
            $start,
            $end,
            $amount,
            $extra,
            $request->reason,
            $request->status->label(),
            $request->approvalSteps->filter(fn (ApprovalStep $step): bool => $step->actor !== null)->map(fn (ApprovalStep $step): string => $step->actor->name)->implode(', '),
            $request->created_at?->format('Y-m-d H:i'),
            $request->decided_at?->format('Y-m-d H:i'),
        ];
    }
}
