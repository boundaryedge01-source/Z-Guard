<?php

use App\Domain\Approvals\ApprovalService;
use App\Domain\Leave\LeaveRequestService;
use App\Domain\Overtime\OvertimeRequestService;
use App\Enums\ApprovalStepStatus;
use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Pages\LeaveBalances;
use App\Filament\Resources\ApprovalFlows\Pages\CreateApprovalFlow;
use App\Filament\Resources\LeaveRequests\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequests\Pages\ListLeaveRequests;
use App\Filament\Resources\LeaveRequests\Pages\ViewLeaveRequest;
use App\Filament\Resources\OvertimeRequests\Pages\EditOvertimeRequest;
use App\Filament\Resources\Resignations\Pages\CreateResignation;
use App\Filament\Widgets\RequestStats;
use App\Models\ApprovalFlow;
use App\Models\ApprovalStep;
use App\Models\Department;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Resignation;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-09 09:00:00');
    $this->org = makeRequestOrg();
});

function submitLeave(User $employee, array $overrides = []): LeaveRequest
{
    return app(LeaveRequestService::class)->create($employee->employee, [
        'leave_type_id' => leaveTypeId('CUTI_TAHUNAN'),
        'start_date' => '2026-12-14',
        'end_date' => '2026-12-15',
        'reason' => 'Acara keluarga',
        ...$overrides,
    ], null, $employee);
}

it('lets hr create a leave request on behalf of an employee that still goes through the flow', function () {
    $this->actingAs($this->org->hr);

    Livewire::test(CreateLeaveRequest::class)
        ->fillForm([
            'employee_id' => $this->org->employee->employee_id,
            'leave_type_id' => leaveTypeId('CUTI_TAHUNAN'),
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-16',
            'reason' => 'Diinput HR',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $request = LeaveRequest::query()->sole();
    expect($request->status)->toBe(RequestStatus::Pending)
        ->and($request->days)->toBe(3)
        ->and($request->submitted_by)->toBe($this->org->hr->id)
        ->and($request->currentApprovalStep()->approver_user_id)->toBe($this->org->supervisor->id);
});

it('shows domain validation errors on the form fields', function () {
    submitLeave($this->org->employee);
    $this->actingAs($this->org->hr);

    Livewire::test(CreateLeaveRequest::class)
        ->fillForm([
            'employee_id' => $this->org->employee->employee_id,
            'leave_type_id' => leaveTypeId('CUTI_TAHUNAN'),
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason' => 'Bentrok',
        ])
        ->call('create')
        ->assertHasFormErrors(['start_date']);

    expect(LeaveRequest::query()->count())->toBe(1);
});

it('lets each approver decide from the inbox and the detail page', function () {
    $request = submitLeave($this->org->employee);

    $this->actingAs($this->org->supervisor);
    $step = $request->currentApprovalStep();

    Livewire::test(ApprovalInbox::class)
        ->assertCanSeeTableRecords([$step])
        ->callAction(TestAction::make('approve')->table($step), data: ['note' => 'OK dari Danru'])
        ->assertHasNoActionErrors()
        ->assertCanNotSeeTableRecords([$step]);

    expect($step->refresh()->status)->toBe(ApprovalStepStatus::Approved)
        ->and($step->note)->toBe('OK dari Danru');

    $this->actingAs($this->org->hr);
    Livewire::test(ViewLeaveRequest::class, ['record' => $request->getRouteKey()])
        ->assertActionVisible('approve')
        ->callAction('approve')
        ->assertHasNoActionErrors();

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
});

it('requires a note to reject', function () {
    $request = submitLeave($this->org->employee);
    $this->actingAs($this->org->supervisor);

    Livewire::test(ViewLeaveRequest::class, ['record' => $request->getRouteKey()])
        ->callAction('reject', data: ['note' => ''])
        ->assertHasActionErrors(['note' => 'required']);

    Livewire::test(ViewLeaveRequest::class, ['record' => $request->getRouteKey()])
        ->callAction('reject', data: ['note' => 'Personel kurang'])
        ->assertHasNoActionErrors();

    expect($request->refresh()->status)->toBe(RequestStatus::Rejected);
});

it('hides approve actions from users whose turn it is not', function () {
    $request = submitLeave($this->org->employee);
    $this->actingAs($this->org->hr);

    Livewire::test(ViewLeaveRequest::class, ['record' => $request->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject');

    Livewire::test(ApprovalInbox::class)->assertCountTableRecords(0);
});

it('bulk approves the selected inbox items', function () {
    $first = submitLeave($this->org->employee);
    $second = submitLeave($this->org->peer, ['start_date' => '2026-12-21', 'end_date' => '2026-12-21', 'leave_type_id' => leaveTypeId('IZIN_PRIBADI')]);
    $this->actingAs($this->org->supervisor);

    Livewire::test(ApprovalInbox::class)
        ->selectTableRecords([$first->currentApprovalStep(), $second->currentApprovalStep()])
        ->callAction(TestAction::make('bulkApprove')->table()->bulk())
        ->assertHasNoActionErrors();

    foreach ([$first, $second] as $request) {
        expect($request->refresh()->currentApprovalStep()->role_name)->toBe(User::ROLE_ADMIN_HR);
    }

    expect(ApprovalInbox::getNavigationBadge())->toBeNull();
});

it('scopes the request list of a supervisor to the team and steps they act on', function () {
    $own = submitLeave($this->org->employee);
    $outsider = employeeAccount(['department_id' => $this->org->department->id]);
    $other = submitLeave($outsider);

    $this->actingAs($this->org->supervisor);

    Livewire::test(ListLeaveRequests::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);

    $this->get("/admin/leave-requests/{$other->id}")->assertNotFound();
});

it('fills overtime hours when editing and saves changes through the service', function () {
    $request = app(OvertimeRequestService::class)->create($this->org->employee->employee, [
        'work_date' => '2026-12-09', 'start_time' => '17:30', 'end_time' => '19:30', 'reason' => 'Patroli tambahan',
    ], null, $this->org->employee);

    $this->actingAs($this->org->hr);

    Livewire::test(EditOvertimeRequest::class, ['record' => $request->getRouteKey()])
        ->assertSchemaStateSet(['start_time' => '17:30', 'end_time' => '19:30'])
        ->fillForm(['end_time' => '20:30'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($request->refresh()->minutes)->toBe(180);
});

it('lets hr record a resignation with a past last working date', function () {
    $this->actingAs($this->org->hr);

    Livewire::test(CreateResignation::class)
        ->fillForm([
            'employee_id' => $this->org->peer->employee_id,
            'last_working_date' => '2026-12-01',
            'reason' => 'Sudah tidak masuk sejak awal bulan',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Resignation::query()->sole()->last_working_date->toDateString())->toBe('2026-12-01');
});

it('creates a department approval flow and rejects a duplicate', function () {
    $this->actingAs($this->org->hr);
    $department = Department::query()->where('code', '!=', 'SS')->firstOrFail();

    Livewire::test(CreateApprovalFlow::class)
        ->fillForm([
            'name' => 'Lembur divisi khusus',
            'request_type' => RequestType::Overtime->value,
            'department_id' => $department->id,
            'is_active' => true,
            'steps' => [
                ['approver_type' => ApproverType::Supervisor->value],
                ['approver_type' => ApproverType::Role->value, 'role_name' => User::ROLE_ADMIN_HR],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $flow = ApprovalFlow::query()->where('department_id', $department->id)->sole();
    expect($flow->steps->pluck('approver_type')->all())->toBe([ApproverType::Supervisor, ApproverType::Role])
        ->and($flow->steps->pluck('sequence')->all())->toBe([1, 2]);

    Livewire::test(CreateApprovalFlow::class)
        ->fillForm([
            'name' => 'Lembur default kedua',
            'request_type' => RequestType::Overtime->value,
            'department_id' => null,
            'steps' => [['approver_type' => ApproverType::Supervisor->value]],
        ])
        ->call('create')
        ->assertHasFormErrors(['request_type' => 'unique']);
});

it('shows and adjusts the annual leave balance', function () {
    submitLeave($this->org->employee);
    $this->actingAs($this->org->hr);

    Livewire::test(LeaveBalances::class)
        ->assertCanSeeTableRecords([$this->org->employee->employee])
        ->assertTableColumnStateSet('remaining', 10, $this->org->employee->employee)
        ->callAction(TestAction::make('adjust')->table($this->org->employee->employee), data: ['adjustment_days' => 2, 'note' => 'Kompensasi lembur hari raya'])
        ->assertHasNoActionErrors();

    expect(LeaveBalance::query()->sole())
        ->adjustment_days->toBe(2)
        ->year->toBe(2026);
});

it('summarises requests on the dashboard', function () {
    $request = submitLeave($this->org->employee, ['start_date' => '2026-12-09', 'end_date' => '2026-12-09', 'leave_type_id' => leaveTypeId('IZIN_PRIBADI')]);
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    app(ApprovalService::class)->approve($request, $admin);
    app(ApprovalService::class)->approve($request, $admin);
    submitLeave($this->org->peer);

    $this->actingAs($this->org->supervisor);

    Livewire::test(RequestStats::class)
        ->assertSee('Menunggu keputusan Anda')
        ->assertSee('Izin/cuti 1')
        ->assertSee('Sedang izin/cuti hari ini');
});

it('prints a request and serves its attachment only to people who may see it', function () {
    $request = submitLeave($this->org->employee);
    Storage::disk('local')->put('requests/leave/surat.pdf', '%PDF-1.4');
    $request->forceFill(['attachment_path' => 'requests/leave/surat.pdf'])->save();

    $this->actingAs($this->org->hr)
        ->get(route('requests.print', ['leave', $request->id]))
        ->assertOk()
        ->assertSee($this->org->employee->employee->name)
        ->assertSee('Cuti tahunan');

    $this->actingAs($this->org->hr)
        ->get(route('requests.attachment', ['leave', $request->id]))
        ->assertOk();

    $outsiderSupervisor = employeeAccount([], [User::ROLE_SUPERVISOR]);
    $this->actingAs($outsiderSupervisor)
        ->get(route('requests.print', ['leave', $request->id]))
        ->assertForbidden();
});

it('does not list approval steps of another tenant', function () {
    $step = submitLeave($this->org->employee)->currentApprovalStep();

    $other = $this->createTenantFromTemplate('lain');
    tenancy()->initialize($other);
    $this->useHost('lain.localhost');

    expect(ApprovalStep::query()->find($step->id))->toBeNull();
});
