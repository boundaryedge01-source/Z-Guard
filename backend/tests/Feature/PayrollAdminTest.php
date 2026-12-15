<?php

use App\Domain\Payroll\PayrollRunner;
use App\Enums\PayrollPeriodStatus;
use App\Exports\SalariesExport;
use App\Filament\Pages\EmployeeSalaries;
use App\Filament\Pages\PositionSalaries;
use App\Filament\Resources\PayrollPeriods\Pages\ListPayrollPeriods;
use App\Filament\Resources\PayrollPeriods\Pages\ViewPayrollPeriod;
use App\Filament\Resources\PayrollPeriods\PayrollPeriodResource;
use App\Filament\Resources\Payslips\Pages\ViewPayslip;
use App\Imports\SalariesImport;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\SalaryComponent;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->travelTo('2026-12-28 09:00:00');
});

it('runs a payroll period from the web admin', function () {
    $org = makePayrollOrg();
    $this->actingAs($org->payroll);

    Livewire::test(ListPayrollPeriods::class)
        ->callAction('create', data: ['year' => 2026, 'month' => 12])
        ->assertHasNoActionErrors();
    $period = PayrollPeriod::query()->where(['year' => 2026, 'month' => 12])->firstOrFail();

    Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
        ->assertActionVisible('calculate')
        ->assertActionHidden('submit')
        ->callAction('calculate')
        ->assertHasNoActionErrors()
        ->assertRedirect(PayrollPeriodResource::getUrl('view', ['record' => $period]));

    Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
        ->assertSee('Total dibayar')
        ->callAction('submit', data: ['note' => 'Gaji Desember'])
        ->assertHasNoActionErrors();

    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Pending);

    // Admin HR menyetujui dari halaman periode (tahap 1), lalu Direktur (tahap 2).
    $this->actingAs($org->hr);
    $this->get("/admin/payroll-periods/{$period->id}")->assertOk()->assertSee('Gaji Desember 2026');
    $this->get('/admin/payroll-periods')->assertForbidden();
    Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
        ->assertActionHidden('release')
        ->callAction('approve')
        ->assertHasNoActionErrors();

    $this->actingAs($org->director);
    Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
        ->callAction('approve')
        ->assertHasNoActionErrors();
    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Approved);

    $this->actingAs($org->payroll);
    Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
        ->callAction('release')
        ->assertHasNoActionErrors()
        ->callAction('lock')
        ->assertHasNoActionErrors();

    expect($period->refresh()->status)->toBe(PayrollPeriodStatus::Locked);
});

it('opens a payslip, adds an adjustment, and downloads reports', function () {
    $org = makePayrollOrg();
    $this->actingAs($org->payroll);
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $payslip = $period->payslips()->where('employee_id', $org->peer->employee_id)->firstOrFail();

    $this->get("/admin/payslips/{$payslip->id}")->assertOk()->assertSee('Gaji Pokok')->assertSee('Rp 5.000.000');

    Livewire::test(ViewPayslip::class, ['record' => $payslip->getRouteKey()])
        ->callAction('adjust', data: [
            'salary_component_id' => SalaryComponent::query()->where('code', 'PENYESUAIAN')->value('id'),
            'amount' => 250000,
            'reason' => 'Bonus jaga Natal',
        ])
        ->assertHasNoActionErrors();
    expect($payslip->refresh()->gross)->toBe(5250000);

    $pdf = $this->get("/admin/payslips/{$payslip->id}/pdf")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');

    foreach (['export_recap', 'export_bank', 'export_bpjs', 'export_pph21'] as $action) {
        Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
            ->callAction($action)
            ->assertFileDownloaded();
    }
});

it('keeps salaries away from hr and supervisors', function () {
    $org = makePayrollOrg();
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period);
    $payslip = $period->payslips()->firstOrFail();

    foreach ([$org->hr, $org->supervisor] as $user) {
        $this->actingAs($user);
        $this->get('/admin/payroll-periods')->assertForbidden();
        $this->get("/admin/payroll-periods/{$period->id}")->assertForbidden();
        $this->get("/admin/payslips/{$payslip->id}")->assertForbidden();
        $this->get("/admin/payslips/{$payslip->id}/pdf")->assertForbidden();
        $this->get('/admin/employee-salaries')->assertForbidden();
        $this->get('/admin/position-salaries')->assertForbidden();
        $this->get('/admin/salary-components')->assertForbidden();
    }

    $this->actingAs($org->payroll)->get('/admin/employee-salaries')->assertOk()->assertSee($org->employee->employee->name);
});

it('sets position and employee salaries from the payroll pages', function () {
    $org = makePayrollOrg();
    $this->actingAs($org->payroll);
    $danru = Position::query()->where('name', 'Danru')->firstOrFail();
    $gapok = SalaryComponent::query()->where('code', 'GAPOK')->value('id');

    Livewire::test(PositionSalaries::class)
        ->callAction(TestAction::make('salary')->table($danru), data: ['items' => [['salary_component_id' => $gapok, 'amount' => 6500000]]])
        ->assertHasNoActionErrors();
    expect((int) $danru->salaryItems()->first()->amount)->toBe(6500000);

    $peer = $org->peer->employee;
    Livewire::test(EmployeeSalaries::class)
        ->callAction(TestAction::make('payroll')->table($peer), data: [
            'ptkp_status' => 'K/2',
            'bpjs_kesehatan' => true,
            'bpjs_ketenagakerjaan' => false,
            'bpjs_jp' => false,
            'payroll_active' => true,
            'items' => [['salary_component_id' => $gapok, 'amount' => 5500000]],
        ])
        ->assertHasNoActionErrors();

    $peer->refresh()->load('payrollProfile', 'salaryItems');
    expect($peer->payrollProfile->ptkp_status->value)->toBe('K/2')
        ->and($peer->payrollProfile->bpjs_ketenagakerjaan)->toBeFalse()
        ->and((int) $peer->salaryItems->first()->amount)->toBe(5500000);
});

it('imports employee salaries from excel', function () {
    $org = makePayrollOrg();
    $nip = $org->peer->employee->nip;
    $rows = [
        ['nip', 'nama', 'jabatan', 'status_ptkp', 'bpjs_kesehatan', 'bpjs_ketenagakerjaan', 'GAPOK', 'TUNJ_JABATAN'],
        [$nip, 'x', 'x', 'k/1', 'ya', 'tidak', 5750000, 300000],
        ['TIDAKADA', 'x', 'x', 'TK/0', '', '', 1000000, ''],
    ];
    $path = tempnam(sys_get_temp_dir(), 'gaji').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    $import = new SalariesImport;
    Excel::import($import, new UploadedFile($path, 'gaji.csv', 'text/csv', null, true));

    $employee = Employee::query()->where('nip', $nip)->with('salaryItems.component', 'payrollProfile')->firstOrFail();
    expect($import->updated)->toBe(1)
        ->and($import->errors[0])->toContain('TIDAKADA')
        ->and($employee->payrollProfile->ptkp_status->value)->toBe('K/1')
        ->and($employee->payrollProfile->bpjs_ketenagakerjaan)->toBeFalse()
        ->and($employee->salaryItems->mapWithKeys(fn ($item) => [$item->component->code => (int) $item->amount])->all())
        ->toMatchArray(['GAPOK' => 5750000, 'TUNJ_JABATAN' => 300000]);

    expect((new SalariesExport(Employee::query()))->headings())->toContain('GAPOK', 'UANG_MAKAN')->not->toContain('PPH21');
});
