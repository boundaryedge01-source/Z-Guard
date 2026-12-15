<?php

use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Payroll\LoanService;
use App\Domain\Payroll\PayrollException;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Enums\OvertimeDayType;
use App\Enums\PayrollPeriodStatus;
use App\Enums\PtkpStatus;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\SalaryComponent;
use App\Models\User;
use App\Notifications\PayslipReleased;
use App\Support\Crypto\ColumnEncryptor;
use App\Support\Crypto\DataEncrypter;
use App\Support\Crypto\EncryptedColumns;
use Database\Seeders\PayrollDefaultsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Organisasi uji penggajian: Anggota bergaji pokok Rp5 jt, satu pegawai punya tunjangan khusus, ada Direktur untuk approval.
 */
function makePayrollOrg(): object
{
    $org = makeRequestOrg();
    (new PayrollDefaultsSeeder)->run();

    $component = fn (string $code): SalaryComponent => SalaryComponent::query()->where('code', $code)->firstOrFail();
    $anggota = Position::query()->where('name', 'Anggota')->firstOrFail();
    $anggota->salaryItems()->create(['salary_component_id' => $component('GAPOK')->id, 'amount' => 5000000]);
    $anggota->salaryItems()->create(['salary_component_id' => $component('UANG_MAKAN')->id, 'amount' => 20000]);
    $org->employee->employee->salaryItems()->create(['salary_component_id' => $component('TUNJ_JABATAN')->id, 'amount' => 500000]);
    $org->employee->employee->payrollProfile()->create(['ptkp_status' => PtkpStatus::K1]);

    $org->payroll = makePanelUser(User::ROLE_ADMIN_PAYROLL);
    $org->director = employeeAccount(['position_id' => Position::query()->where('name', 'Direktur')->value('id')]);

    return $org;
}

function payslipOf(PayrollPeriod $period, User $user): Payslip
{
    return Payslip::query()->where('payroll_period_id', $period->id)->where('employee_id', $user->employee_id)->with('items')->firstOrFail();
}

function approveRun(PayrollPeriod $period, User ...$approvers): void
{
    $run = $period->runs()->latest('id')->firstOrFail();
    foreach ($approvers as $approver) {
        app(ApprovalService::class)->approve($run, $approver);
    }
}

it('runs a monthly payroll from calculation to release', function () {
    $this->travelTo('2027-01-04 09:00:00');
    Notification::fake();
    $org = makePayrollOrg();

    OvertimeRequest::query()->forceCreate([
        'employee_id' => $org->employee->employee_id,
        'work_date' => '2026-12-12',
        'start_at' => '2026-12-12 17:00:00',
        'end_at' => '2026-12-12 19:00:00',
        'minutes' => 120,
        'day_type' => OvertimeDayType::Workday,
        'reason' => 'Pengamanan acara',
        'status' => RequestStatus::Approved,
    ]);

    $period = PayrollPeriod::forMonth(2026, 12);
    $count = app(PayrollRunner::class)->run($period, $org->payroll);

    expect($count)->toBe(5)->and($period->refresh()->status)->toBe(PayrollPeriodStatus::Calculated);

    $slip = payslipOf($period, $org->employee);
    // Lembur 2 jam hari kerja = 3,5 jam setara × (5.500.000 / 173).
    expect($slip->items->firstWhere('code', 'GAPOK')->amount)->toBe(5000000)
        ->and($slip->items->firstWhere('code', 'TUNJ_JABATAN')->amount)->toBe(500000)
        ->and($slip->items->firstWhere('code', 'LEMBUR')->amount)->toBe((int) round(5500000 * 3.5 / 173))
        ->and($slip->snapshot['ptkp_status'])->toBe('K/1')
        ->and($slip->snapshot['tax_method'])->toBe('pasal17')
        ->and($slip->net)->toBe($slip->gross - $slip->deductions);

    // Nominal di database selalu terenkripsi.
    $raw = DB::table('payslips')->where('id', $slip->id)->first();
    expect(is_numeric($raw->net))->toBeFalse()
        ->and($raw->net)->not->toContain((string) $slip->net)
        ->and(is_numeric(DB::table('payslip_items')->value('amount')))->toBeFalse();

    $run = app(PayrollService::class)->submit($period, $org->payroll, 'Mohon disetujui');
    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Pending)
        ->and($run->approvalSteps()->count())->toBe(2)
        ->and(app(ApprovalService::class)->pendingFor($org->hr)->count())->toBe(1)
        ->and(app(ApprovalService::class)->pendingFor($org->hr, employeeRequestsOnly: true)->count())->toBe(0);

    approveRun($period, $org->hr, $org->director);
    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Approved);

    app(PayrollService::class)->release($period, $org->payroll);
    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Released);
    Notification::assertSentTo($org->employee, PayslipReleased::class);

    app(PayrollService::class)->lock($period, $org->payroll);
    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Locked)
        ->and(AuditLog::query()->whereIn('event', ['payroll.calculated', 'payroll.released', 'payroll.locked'])->count())->toBe(3)
        ->and(json_encode(DB::table('audit_logs')->pluck('context')))->not->toContain((string) $slip->net)
        ->and(app(AuditChainVerifier::class)->verify()->valid)->toBeTrue();

    expect(fn () => app(PayrollRunner::class)->run($period, $org->payroll))->toThrow(PayrollException::class);
});

it('returns a rejected payroll to calculated so it can be fixed', function () {
    $org = makePayrollOrg();
    $period = PayrollPeriod::forMonth(2026, 11);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $run = app(PayrollService::class)->submit($period, $org->payroll);

    app(ApprovalService::class)->reject($run, $org->hr, 'Lembur belum lengkap');

    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Calculated)
        ->and($run->refresh()->status)->toBe(RequestStatus::Rejected);
});

it('keeps manual adjustments when payroll is recalculated', function () {
    $org = makePayrollOrg();
    $period = PayrollPeriod::forMonth(2026, 11);
    app(PayrollRunner::class)->run($period, $org->payroll);

    $bonus = SalaryComponent::query()->where('code', 'PENYESUAIAN')->firstOrFail();
    app(PayrollService::class)->adjust($period, $org->peer->employee, $bonus, 750000, 'Rapel Oktober', $org->payroll);
    app(PayrollRunner::class)->run($period, $org->payroll);

    $slip = payslipOf($period, $org->peer);
    expect($slip->items->firstWhere('code', 'PENYESUAIAN')->amount)->toBe(750000)
        ->and($slip->gross)->toBe(5000000 + 750000)
        ->and(AuditLog::query()->where('event', 'payslip.adjusted')->first()->context)->not->toHaveKey('amount');
});

it('rejects backdated requests inside an approved payroll period', function () {
    $this->travelTo('2027-01-03 08:00:00');
    $org = makePayrollOrg();
    PayrollPeriod::forMonth(2026, 12)->update(['status' => PayrollPeriodStatus::Approved]);

    $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
        'leave_type_id' => leaveTypeId('IZIN_PRIBADI'),
        'start_date' => '2026-12-30',
        'end_date' => '2026-12-30',
        'reason' => 'Urusan keluarga',
    ])->assertUnprocessable()->assertJsonValidationErrors(['start_date' => 'Periode gaji Desember 2026 sudah disetujui']);

    $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
        'work_date' => '2026-12-31',
        'start_time' => '17:00',
        'end_time' => '19:00',
        'reason' => 'Jaga malam tahun baru',
    ])->assertUnprocessable()->assertJsonValidationErrors(['work_date']);
});

it('deducts unpaid leave from the basic salary', function () {
    $this->travelTo('2026-12-01 08:00:00');
    $org = makePayrollOrg();

    $this->actingAs($org->peer, 'sanctum')->postJson('/api/v1/leave-requests', [
        'leave_type_id' => leaveTypeId('IZIN_PRIBADI'),
        'start_date' => '2026-12-07',
        'end_date' => '2026-12-08',
        'reason' => 'Urusan keluarga',
    ])->assertCreated();
    $leave = $org->peer->employee->leaveRequests()->firstOrFail();
    while ($leave->refresh()->status === RequestStatus::Pending) {
        app(ApprovalService::class)->approve($leave, User::role(User::ROLE_SUPERADMIN)->first() ?? makePanelUser(User::ROLE_SUPERADMIN));
    }

    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period);

    // Desember 2026: 27 hari kerja (Senin–Sabtu); 2 hari izin pribadi memotong gaji pokok.
    expect(payslipOf($period, $org->peer)->items->firstWhere('code', 'POT_ABSEN')->amount)->toBe(intdiv(5000000 * 2, 27));
});

it('schedules an approved loan and deducts it from the next payroll', function () {
    $this->travelTo('2026-11-20 08:00:00');
    $org = makePayrollOrg();

    $loan = app(LoanService::class)->create($org->peer->employee, [
        'amount' => 1000000,
        'tenor_months' => 3,
        'reason' => 'Biaya sekolah anak',
    ], null, $org->peer);
    app(ApprovalService::class)->approve($loan, $org->supervisor);
    app(ApprovalService::class)->approve($loan, $org->hr);

    $loan->refresh()->load('installments');
    expect($loan->status)->toBe(RequestStatus::Approved)
        ->and($loan->installments->pluck('period')->all())->toBe(['2026-12', '2027-01', '2027-02'])
        ->and($loan->installments->pluck('amount')->all())->toBe([333333, 333333, 333334])
        ->and(is_numeric(DB::table('loans')->value('amount')))->toBeFalse();

    expect(fn () => app(LoanService::class)->create($org->peer->employee, ['amount' => 500000, 'tenor_months' => 1, 'reason' => 'Lagi'], null, $org->peer))
        ->toThrow(ValidationException::class);

    $november = PayrollPeriod::forMonth(2026, 11);
    app(PayrollRunner::class)->run($november);
    expect(payslipOf($november, $org->peer)->items->firstWhere('code', 'KASBON'))->toBeNull();

    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    expect(payslipOf($period, $org->peer)->items->firstWhere('code', 'KASBON')->amount)->toBe(333333);

    $period->update(['status' => PayrollPeriodStatus::Approved]);
    app(PayrollService::class)->release($period, $org->payroll);

    expect($loan->installments()->whereNotNull('paid_at')->count())->toBe(1)
        ->and(app(LoanService::class)->summary($org->peer->employee)['outstanding'])->toBe(666667);
});

it('re-encrypts payroll amounts during key rotation', function () {
    $org = makePayrollOrg();
    $period = PayrollPeriod::forMonth(2026, 11);
    app(PayrollRunner::class)->run($period);
    $slip = payslipOf($period, $org->employee);
    $oldKey = config('zguard.crypto.key');
    $oldCiphertext = DB::table('payslips')->where('id', $slip->id)->value('net');

    config([
        'zguard.crypto.key' => 'base64:'.base64_encode(random_bytes(32)),
        'zguard.crypto.previous_keys' => [$oldKey],
    ]);

    foreach (['payslips', 'payslip_items', 'position_salary_items', 'employee_salary_items'] as $table) {
        $spec = EncryptedColumns::tenant()[$table];
        app(ColumnEncryptor::class)->process($table, $spec['columns'], $spec['blind']);
    }

    $newCiphertext = DB::table('payslips')->where('id', $slip->id)->value('net');
    expect($newCiphertext)->not->toBe($oldCiphertext)
        ->and(app(DataEncrypter::class)->usesPreviousKey($newCiphertext))->toBeFalse();

    config(['zguard.crypto.previous_keys' => []]);
    expect(Payslip::find($slip->id)->net)->toBe($slip->net)
        ->and(Payslip::find($slip->id)->snapshot['ptkp_status'])->toBe('K/1');
});

it('skips employees who joined after the period or whose payroll is disabled', function () {
    $org = makePayrollOrg();
    $org->manager->employee->update(['join_date' => '2027-02-01']);
    $org->director->employee->payrollProfile()->create(['payroll_active' => false]);
    Employee::factory()->create(['is_active' => false]);

    $period = PayrollPeriod::forMonth(2026, 11);

    expect(app(PayrollRunner::class)->run($period))->toBe(3);
});
