<?php

use App\Domain\Approvals\ApprovalService;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use Illuminate\Support\Facades\Notification;

/**
 * Hitung, setujui, dan (opsional) rilis gaji Desember 2026 untuk organisasi uji.
 */
function payrollPeriodFor(object $org, bool $release = true): PayrollPeriod
{
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $run = app(PayrollService::class)->submit($period, $org->payroll, null);
    app(ApprovalService::class)->approve($run, $org->hr);
    app(ApprovalService::class)->approve($run, $org->director);

    if ($release) {
        app(PayrollService::class)->release($period->refresh(), $org->payroll);
    }

    return $period->refresh();
}

beforeEach(function () {
    $this->travelTo('2027-01-04 09:00:00');
    Notification::fake();
});

it('shows released payslips to their owner only', function () {
    $org = makePayrollOrg();
    $period = payrollPeriodFor($org);
    $mine = payslipOf($period, $org->employee);
    $peers = payslipOf($period, $org->peer);

    $this->actingAs($org->employee, 'sanctum')->getJson('/api/v1/payslips')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.period.label', 'Desember 2026')
        ->assertJsonPath('data.0.net', $mine->net)
        ->assertJsonMissingPath('data.0.items');

    $this->getJson("/api/v1/payslips/{$mine->id}")
        ->assertOk()
        ->assertJsonPath('data.gross', $mine->gross)
        ->assertJsonPath('data.items.0.code', 'GAPOK')
        ->assertJsonPath('data.items.0.amount', 5000000);

    expect($mine->refresh()->viewed_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'payslip.viewed')->where('subject_id', $mine->id)->exists())->toBeTrue();

    $this->getJson("/api/v1/payslips/{$peers->id}")->assertNotFound();
    $this->get("/api/v1/payslips/{$peers->id}/pdf")->assertNotFound();

    $pdf = $this->get("/api/v1/payslips/{$mine->id}/pdf")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF')
        ->and(AuditLog::query()->where('event', 'payslip.pdf')->where('subject_id', $mine->id)->exists())->toBeTrue();
});

it('hides payslips until the period is released', function () {
    $org = makePayrollOrg();
    $period = payrollPeriodFor($org, release: false);
    $mine = payslipOf($period, $org->employee);

    $this->actingAs($org->employee, 'sanctum')->getJson('/api/v1/payslips')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/payslips/{$mine->id}")->assertNotFound();
    $this->get("/api/v1/payslips/{$mine->id}/pdf")->assertNotFound();
});

it('keeps payroll runs out of the mobile approval inbox', function () {
    $org = makePayrollOrg();
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $run = app(PayrollService::class)->submit($period, $org->payroll, null);

    app(ApprovalService::class)->approve($run, $org->hr);

    // Direktur punya tahap yang menunggu, tetapi persetujuan gaji hanya lewat panel web.
    expect(app(ApprovalService::class)->canAct($run->refresh(), $org->director))->toBeTrue();
    $this->actingAs($org->director, 'sanctum')->getJson('/api/v1/approvals')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/approvals/payroll_run/{$run->id}")->assertNotFound();
    $this->postJson("/api/v1/approvals/payroll_run/{$run->id}/approve")->assertNotFound();
});

it('submits, approves and summarises a loan through the api', function () {
    $org = makePayrollOrg();

    $this->actingAs($org->peer, 'sanctum')->getJson('/api/v1/loans/summary')
        ->assertOk()
        ->assertJsonPath('data.outstanding', 0)
        ->assertJsonPath('data.max_tenor', 12)
        ->assertJsonPath('data.min_amount', 50000);

    $this->postJson('/api/v1/loan-requests', ['amount' => 10000, 'tenor_months' => 2, 'reason' => 'Biaya sekolah'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $id = $this->postJson('/api/v1/loan-requests', ['amount' => 1000000, 'tenor_months' => 4, 'reason' => 'Biaya sekolah'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'loan')
        ->assertJsonPath('data.details.amount', 1000000)
        ->assertJsonPath('data.details.tenor_months', 4)
        ->json('data.id');

    $this->putJson("/api/v1/loan-requests/{$id}", ['amount' => 1200000, 'tenor_months' => 4, 'reason' => 'Biaya sekolah anak'])
        ->assertOk()
        ->assertJsonPath('data.details.amount', 1200000);

    $this->actingAs($org->employee, 'sanctum')->getJson("/api/v1/loan-requests/{$id}")->assertNotFound();

    $this->actingAs($org->supervisor, 'sanctum')->getJson('/api/v1/approvals')
        ->assertOk()
        ->assertJsonPath('data.0.type', 'loan');
    $this->postJson("/api/v1/approvals/loan/{$id}/approve")->assertOk();
    app(ApprovalService::class)->approve(Loan::query()->findOrFail($id), $org->hr);

    expect(Loan::query()->find($id)->status)->toBe(RequestStatus::Approved);

    $this->actingAs($org->peer, 'sanctum')->getJson("/api/v1/loan-requests/{$id}")
        ->assertOk()
        ->assertJsonCount(4, 'data.details.installments')
        ->assertJsonPath('data.details.installments.0.period', '2027-02')
        ->assertJsonPath('data.details.outstanding', 1200000);

    $this->getJson('/api/v1/loans/summary')
        ->assertOk()
        ->assertJsonPath('data.outstanding', 1200000)
        ->assertJsonPath('data.next_installment.period', '2027-02')
        ->assertJsonPath('data.next_installment.amount', 300000);
});
