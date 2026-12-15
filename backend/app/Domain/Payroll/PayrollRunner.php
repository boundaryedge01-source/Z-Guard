<?php

namespace App\Domain\Payroll;

use App\Domain\Audit\AuditLogger;
use App\Domain\Leave\LeaveRequestService;
use App\Enums\AttendanceStatus;
use App\Enums\PayrollPeriodStatus;
use App\Enums\PtkpStatus;
use App\Enums\RequestStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LoanInstallment;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\PayrollRateSet;
use App\Models\Payslip;
use App\Models\Resignation;
use App\Models\SalaryComponent;
use App\Models\Setting;
use App\Models\TerRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mengumpulkan data kehadiran, lembur, kasbon, dan komponen gaji dari database, lalu menyimpan slip hasil PayrollCalculator.
 */
class PayrollRunner
{
    public function __construct(
        private PayrollCalculator $calculator,
        private LeaveRequestService $leaves,
    ) {}

    /**
     * Hitung (ulang) seluruh slip satu periode. Mengembalikan jumlah slip.
     *
     * @throws PayrollException
     */
    public function run(PayrollPeriod $period, ?User $actor = null): int
    {
        if (! $period->status->isEditable()) {
            throw new PayrollException('Periode '.$period->label().' sudah '.mb_strtolower($period->status->label()).' dan tidak bisa dihitung ulang.');
        }

        $context = $this->context($period);
        $lastWorkingDates = Resignation::query()
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('last_working_date', '>=', $period->start_date->toDateString())
            ->pluck('last_working_date', 'employee_id')
            ->map(fn (mixed $date): CarbonImmutable => CarbonImmutable::parse($date));

        $employees = Employee::query()
            ->with(['position.salaryItems', 'salaryItems', 'payrollProfile'])
            ->where(fn (Builder $query) => $query
                ->where('is_active', true)
                ->orWhereIn('id', $lastWorkingDates->filter(fn (CarbonImmutable $date): bool => $date->lessThanOrEqualTo($period->end_date))->keys()))
            ->where(fn (Builder $query) => $query->whereNull('join_date')->orWhereDate('join_date', '<=', $period->end_date->toDateString()))
            ->whereDoesntHave('payrollProfile', fn (Builder $profile) => $profile->where('payroll_active', false))
            ->orderBy('nip')
            ->get();

        $count = DB::transaction(function () use ($period, $employees, $context, $lastWorkingDates): int {
            // Cicilan kasbon yang sempat dialokasikan ke hitungan sebelumnya dilepas dulu.
            LoanInstallment::query()
                ->whereIn('payslip_id', $period->payslips()->select('id'))
                ->whereNull('paid_at')
                ->update(['payslip_id' => null]);

            $kept = [];
            foreach ($employees as $employee) {
                $lastDate = $lastWorkingDates->get($employee->id);
                $input = $this->input($period, $employee, $context, $lastDate);
                if ($input === null) {
                    continue;
                }

                $kept[] = $this->store($period, $employee, $this->calculator->calculate($input))->id;
            }

            $period->payslips()->whereNotIn('id', $kept)->delete();

            return count($kept);
        });

        $period->update([
            'status' => PayrollPeriodStatus::Calculated,
            'employee_count' => $count,
            'calculated_at' => now(),
            'calculated_by' => $actor?->id,
        ]);

        app(AuditLogger::class)->record('payroll.calculated', $period, ['period' => $period->code(), 'employees' => $count], $actor);

        return $count;
    }

    /**
     * Total periode (didekripsi per slip) untuk ringkasan, persetujuan, dan rekap.
     *
     * @return array{employees: int, gross: int, deductions: int, net: int, pph21: int, bpjs_employee: int, bpjs_company: int}
     */
    public function totals(PayrollPeriod $period): array
    {
        $totals = ['employees' => 0, 'gross' => 0, 'deductions' => 0, 'net' => 0, 'pph21' => 0, 'bpjs_employee' => 0, 'bpjs_company' => 0];

        foreach ($period->payslips()->get() as $payslip) {
            $totals['employees']++;
            foreach (['gross', 'deductions', 'net', 'pph21', 'bpjs_employee', 'bpjs_company'] as $key) {
                $totals[$key] += (int) $payslip->{$key};
            }
        }

        return $totals;
    }

    /**
     * @return array{rates: array<string, mixed>, ter: array<string, list<array{0: ?int, 1: float}>>, components: Collection<int, SalaryComponent>, holidays: list<string>, workdays: int, working_days: int, late_rate: int, adjustments: Collection<int, Collection<int, PayrollAdjustment>>}
     */
    private function context(PayrollPeriod $period): array
    {
        $holidays = Holiday::query()
            ->whereBetween('date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
            ->pluck('date')
            ->map(fn (mixed $date): string => CarbonImmutable::parse($date)->toDateString())
            ->all();
        $workdays = (int) Setting::get('overtime.workdays_per_week', 6);
        $lateEnabled = (bool) Setting::get('attendance.late_deduction_enabled', false);

        return [
            'rates' => PayrollRateSet::ratesFor($period->end_date),
            'ter' => TerRate::table() ?: [],
            'components' => SalaryComponent::query()->where('is_active', true)->get()->keyBy('id'),
            'holidays' => $holidays,
            'workdays' => $workdays,
            'working_days' => WorkCalendar::workingDays($period->start_date, $period->end_date, $workdays, $holidays),
            'late_rate' => $lateEnabled ? (int) Setting::get('payroll.late_deduction_per_minute', 0) : 0,
            'adjustments' => $period->adjustments()->with('component')->get()->groupBy('employee_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function input(PayrollPeriod $period, Employee $employee, array $context, ?CarbonImmutable $lastWorkingDate): ?PayrollInput
    {
        $start = $period->start_date;
        $end = $period->end_date;
        $from = $employee->join_date !== null && $employee->join_date->greaterThan($start) ? CarbonImmutable::parse($employee->join_date) : $start;
        $to = $lastWorkingDate !== null && $lastWorkingDate->lessThan($end) ? $lastWorkingDate : $end;
        if ($to->lessThan($from)) {
            return null;
        }

        $warnings = [];
        $profile = $employee->payrollProfile;
        if ($profile === null) {
            $warnings[] = 'Status PTKP belum diisi, dihitung sebagai TK/0.';
        }

        $attendances = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->get(['check_in_at', 'status', 'late_minutes']);

        $range = [$from->toDateString(), $to->toDateString()];
        $isFinalMonth = $period->month === 12 || ($lastWorkingDate !== null && $lastWorkingDate->lessThanOrEqualTo($end));
        $ytd = $this->yearToDate($employee, $period);

        // Pasal 17 akhir tahun butuh slip bulan-bulan sebelumnya. Bila belum ada di sistem (mis. baru mulai
        // memakai Z-Guard), PPh 21 hanya dari bulan yang tercatat dan bisa kurang potong.
        $firstMonth = $employee->join_date !== null && $employee->join_date->year === $period->year ? $employee->join_date->month : 1;
        $expectedMonths = max(0, $period->month - $firstMonth);
        if ($isFinalMonth && $ytd['months'] < $expectedMonths) {
            $warnings[] = sprintf(
                'Slip tahun %d baru tercatat %d dari %d bulan sebelumnya. PPh 21 akhir tahun hanya menghitung bulan yang tercatat; periksa dengan bagian pajak.',
                $period->year,
                $ytd['months'],
                $expectedMonths,
            );
        }

        return new PayrollInput(
            month: $period->month,
            ptkp: $profile?->ptkp_status ?? PtkpStatus::TK0,
            components: $this->components($employee, $context['components']),
            workingDays: $context['working_days'],
            employedWorkingDays: WorkCalendar::workingDays($from, $to, $context['workdays'], $context['holidays']),
            rates: $context['rates'],
            terTable: $context['ter'],
            bpjsKesehatan: $profile?->bpjs_kesehatan ?? true,
            bpjsKetenagakerjaan: $profile?->bpjs_ketenagakerjaan ?? true,
            bpjsJp: $profile?->bpjs_jp ?? true,
            daysPresent: $attendances->whereNotNull('check_in_at')->count(),
            absentDays: $attendances->where('status', AttendanceStatus::Alpa)->count() + $this->unpaidLeaveDays($employee, $from, $to),
            lateMinutes: $context['late_rate'] > 0 ? (int) $attendances->sum('late_minutes') : 0,
            lateDeductionPerMinute: $context['late_rate'],
            overtime: OvertimeRequest::query()
                ->where('employee_id', $employee->id)
                ->where('status', RequestStatus::Approved->value)
                ->whereBetween('work_date', $range)
                ->get(['minutes', 'day_type'])
                ->map(fn (OvertimeRequest $overtime): array => ['minutes' => $overtime->minutes, 'day_type' => $overtime->day_type])
                ->all(),
            workdaysPerWeek: $context['workdays'],
            adjustments: $this->adjustments($context['adjustments']->get($employee->id)),
            installments: $this->installments($employee, $period),
            isFinalMonth: $isFinalMonth,
            ytd: $ytd,
            warnings: $warnings,
        );
    }

    /**
     * Nominal bawaan jabatan, ditimpa/ditambah nominal khusus pegawai.
     *
     * @param  Collection<int, SalaryComponent>  $components
     * @return list<array{code: string, name: string, type: string, method: string, amount: int, taxable: bool, bpjs_base: bool, overtime_base: bool, sort: int}>
     */
    private function components(Employee $employee, Collection $components): array
    {
        $amounts = [];
        foreach ($employee->position?->salaryItems ?? [] as $item) {
            $amounts[$item->salary_component_id] = (int) $item->amount;
        }
        foreach ($employee->salaryItems as $item) {
            $amounts[$item->salary_component_id] = (int) $item->amount;
        }

        $lines = [];
        foreach ($amounts as $componentId => $amount) {
            $component = $components->get($componentId);
            if ($component === null || $component->isCalculated()) {
                continue;
            }

            $lines[] = [
                'code' => $component->code,
                'name' => $component->name,
                'type' => $component->type->value,
                'method' => $component->method->value,
                'amount' => $amount,
                'taxable' => $component->taxable,
                'bpjs_base' => $component->bpjs_base,
                'overtime_base' => $component->overtime_base,
                'sort' => $component->sort,
            ];
        }

        return $lines;
    }

    /**
     * Hari izin/cuti yang jenisnya memotong gaji, dalam rentang kerja pegawai pada periode ini.
     */
    private function unpaidLeaveDays(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $requests = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved->value)
            ->whereHas('leaveType', fn (Builder $type) => $type->where('deducts_salary', true))
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get(['start_date', 'end_date']);

        $days = [];
        foreach ($requests as $request) {
            $start = $request->start_date->greaterThan($from) ? $request->start_date : $from;
            $end = $request->end_date->lessThan($to) ? $request->end_date : $to;
            foreach ($this->leaves->countedDates($start, $end) as $date) {
                $days[$date->toDateString()] = true;
            }
        }

        return count($days);
    }

    /**
     * @param  Collection<int, PayrollAdjustment>|null  $adjustments
     * @return list<array{code: string, name: string, type: string, amount: int, taxable: bool, sort: int}>
     */
    private function adjustments(?Collection $adjustments): array
    {
        return ($adjustments ?? collect())->map(fn (PayrollAdjustment $adjustment): array => [
            'code' => $adjustment->component->code,
            'name' => $adjustment->component->name,
            'type' => $adjustment->component->type->value,
            'amount' => (int) $adjustment->amount,
            'taxable' => $adjustment->component->taxable,
            'sort' => $adjustment->component->sort,
        ])->values()->all();
    }

    /**
     * Cicilan kasbon jatuh tempo s.d. periode ini yang belum dipotong.
     *
     * @return list<array{id: int, amount: int, label: string}>
     */
    private function installments(Employee $employee, PayrollPeriod $period): array
    {
        return LoanInstallment::query()
            ->with('loan:id,tenor_months')
            ->whereHas('loan', fn (Builder $loan) => $loan->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value))
            ->whereNull('paid_at')
            ->whereNull('payslip_id')
            ->where('period', '<=', $period->code())
            ->orderBy('period')
            ->orderBy('id')
            ->get()
            ->map(fn (LoanInstallment $installment): array => [
                'id' => $installment->id,
                'amount' => (int) $installment->amount,
                'label' => sprintf('cicilan %d/%d', $installment->sequence, $installment->loan->tenor_months),
            ])
            ->all();
    }

    /**
     * Akumulasi slip bulan-bulan sebelumnya di tahun yang sama (untuk PPh 21 Desember/bulan terakhir).
     *
     * @return array{bruto: int, pph21: int, pension: int, months: int}
     */
    private function yearToDate(Employee $employee, PayrollPeriod $period): array
    {
        $ytd = ['bruto' => 0, 'pph21' => 0, 'pension' => 0, 'months' => 0];

        $payslips = Payslip::query()
            ->where('employee_id', $employee->id)
            ->whereHas('period', fn (Builder $query) => $query->where('year', $period->year)->where('month', '<', $period->month))
            ->get();

        foreach ($payslips as $payslip) {
            $ytd['bruto'] += (int) $payslip->tax_bruto;
            $ytd['pph21'] += (int) $payslip->pph21;
            $ytd['pension'] += (int) ($payslip->snapshot['pension_employee'] ?? 0);
            $ytd['months']++;
        }

        return $ytd;
    }

    private function store(PayrollPeriod $period, Employee $employee, PayslipResult $result): Payslip
    {
        $payslip = Payslip::query()->updateOrCreate(
            ['payroll_period_id' => $period->id, 'employee_id' => $employee->id],
            [
                'gross' => $result->gross,
                'deductions' => $result->deductions,
                'net' => $result->net,
                'tax_bruto' => $result->taxBruto,
                'pph21' => $result->pph21,
                'bpjs_employee' => $result->bpjsEmployee,
                'bpjs_company' => $result->bpjsCompany,
                'snapshot' => [
                    ...$result->details,
                    'warnings' => $result->warnings,
                    'employee' => [
                        'nip' => $employee->nip,
                        'name' => $employee->name,
                        'position' => $employee->position?->name,
                    ],
                ],
            ],
        );

        $payslip->items()->delete();
        foreach ($result->items as $item) {
            $payslip->items()->create($item);
        }

        if ($result->paidInstallmentIds !== []) {
            LoanInstallment::query()->whereKey($result->paidInstallmentIds)->update(['payslip_id' => $payslip->id]);
        }

        return $payslip;
    }
}
