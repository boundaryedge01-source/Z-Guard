<?php

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Overtime\OvertimeRequestService;
use App\Enums\ApprovalStepStatus;
use App\Enums\ApproverType;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\ApprovalFlow;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use App\Notifications\RequestDecided;
use App\Notifications\RequestProgressed;
use Illuminate\Support\Facades\Notification;

function annualLeavePayload(array $overrides = []): array
{
    return array_merge([
        'leave_type_id' => LeaveType::query()->where('code', 'CUTI_TAHUNAN')->value('id'),
        'start_date' => '2026-12-14',
        'end_date' => '2026-12-16',
        'reason' => 'Urusan keluarga',
    ], $overrides);
}

beforeEach(function () {
    $this->travelTo('2026-12-09 09:00:00');
    $this->org = makeRequestOrg();
});

it('runs a leave request through supervisor then HR and fills the attendance', function () {
    Notification::fake();
    $org = $this->org;

    $id = $this->actingAs($org->employee, 'sanctum')
        ->postJson('/api/v1/leave-requests', annualLeavePayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.details.days', 3)
        ->assertJsonPath('data.steps.0.status', 'pending')
        ->assertJsonPath('data.steps.1.status', 'waiting')
        ->json('data.id');

    Notification::assertSentTo($org->supervisor, ApprovalRequested::class);
    Notification::assertNotSentTo($org->hr, ApprovalRequested::class);

    $this->actingAs($org->supervisor, 'sanctum')->getJson('/api/v1/approvals')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_approve', true);
    $this->actingAs($org->hr, 'sanctum')->getJson('/api/v1/approvals')->assertForbidden();

    $this->actingAs($org->supervisor, 'sanctum')
        ->postJson("/api/v1/approvals/leave/{$id}/approve", ['note' => 'OK'])
        ->assertOk()
        ->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, 'Persetujuan Anda tercatat. Menunggu '))
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.steps.0.status', 'approved')
        ->assertJsonPath('data.steps.1.status', 'pending');

    Notification::assertSentTo($org->hr, ApprovalRequested::class);
    Notification::assertSentTo($org->employee, RequestProgressed::class);

    app(ApprovalService::class)->approve(LeaveRequest::find($id), $org->hr);

    expect(LeaveRequest::find($id)->status)->toBe(RequestStatus::Approved)
        ->and(app(ApprovalService::class)->approvalMessage(LeaveRequest::find($id)))->toBe('Pengajuan disetujui.');
    Notification::assertSentTo($org->employee, RequestDecided::class);

    $attendances = Attendance::query()->where('employee_id', $org->employee->employee_id)->orderBy('work_date')->get();
    expect($attendances)->toHaveCount(3)
        ->and($attendances->pluck('status')->unique()->all())->toBe([AttendanceStatus::Cuti]);

    $this->actingAs($org->employee, 'sanctum')->getJson('/api/v1/leave-balance?year=2026')
        ->assertOk()
        ->assertJsonPath('data.entitlement', 12)
        ->assertJsonPath('data.used', 3)
        ->assertJsonPath('data.remaining', 9);
});

it('refuses approval from someone who is not the current approver', function () {
    $org = $this->org;
    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())->json('data.id');

    $this->actingAs($org->peer, 'sanctum')->postJson("/api/v1/approvals/leave/{$id}/approve")->assertNotFound();

    expect(fn () => app(ApprovalService::class)->approve(LeaveRequest::find($id), $org->hr))
        ->toThrow(ApprovalException::class);
});

it('never lets employees approve their own request', function () {
    $org = $this->org;
    $request = LeaveRequest::query()->create([
        'employee_id' => $org->supervisor->employee_id,
        'leave_type_id' => annualLeavePayload()['leave_type_id'],
        'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'days' => 1, 'reason' => 'x',
    ]);
    app(ApprovalService::class)->submit($request);

    expect(app(ApprovalService::class)->canAct($request, $org->supervisor))->toBeFalse()
        ->and(app(ApprovalService::class)->pendingFor($org->supervisor)->count())->toBe(0);
});

it('asks admin HR to confirm when the remaining steps have no approver', function () {
    $org = $this->org;
    $org->manager->update(['is_active' => false]);
    $org->hr->update(['is_active' => false]);

    $request = app(OvertimeRequestService::class)->create($org->employee->employee, [
        'work_date' => '2026-12-09', 'start_time' => '17:30', 'end_time' => '19:30', 'reason' => 'Patroli',
    ], null, $org->employee);

    app(ApprovalService::class)->approve($request, $org->supervisor);

    $steps = $request->refresh()->approvalSteps;
    expect($request->status)->toBe(RequestStatus::Pending)
        ->and($steps->pluck('status')->all())->toBe([
            ApprovalStepStatus::Approved, ApprovalStepStatus::Skipped, ApprovalStepStatus::Skipped, ApprovalStepStatus::Pending,
        ])
        ->and($steps->last()->role_name)->toBe(User::ROLE_ADMIN_HR)
        ->and(app(ApprovalService::class)->pendingFor(makePanelUser(User::ROLE_SUPERADMIN))->count())->toBe(1);
});

it('skips steps without an eligible approver and falls back to admin HR', function () {
    $org = $this->org;
    $org->hr->update(['is_active' => false]);
    $loner = employeeAccount(['department_id' => $org->department->id, 'join_date' => now()->subYears(3)]);

    $id = $this->actingAs($loner, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())
        ->assertCreated()
        ->assertJsonPath('data.steps.0.status', 'skipped')
        ->assertJsonPath('data.steps.1.status', 'skipped')
        ->assertJsonPath('data.steps.2.label', 'Konfirmasi Admin HR')
        ->assertJsonPath('data.steps.2.status', 'pending')
        ->json('data.id');

    $superadmin = makePanelUser(User::ROLE_SUPERADMIN);
    app(ApprovalService::class)->approve(LeaveRequest::find($id), $superadmin);

    $step = LeaveRequest::find($id)->approvalSteps->last();
    expect(LeaveRequest::find($id)->status)->toBe(RequestStatus::Approved)
        ->and($step->is_override)->toBeTrue()
        ->and($step->acted_by)->toBe($superadmin->id);
});

it('stops the whole chain on rejection and requires a reason', function () {
    $org = $this->org;
    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())->json('data.id');

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/leave/{$id}/reject")
        ->assertUnprocessable()->assertJsonValidationErrors('note');

    $this->actingAs($org->supervisor, 'sanctum')
        ->postJson("/api/v1/approvals/leave/{$id}/reject", ['note' => 'Personel kurang'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.steps.0.note', 'Personel kurang')
        ->assertJsonPath('data.steps.1.status', 'cancelled');

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/leave/{$id}/approve")
        ->assertUnprocessable()->assertJsonPath('reason', 'already_decided');
    expect(Attendance::count())->toBe(0);
});

it('uses the division flow before the default flow', function () {
    $org = $this->org;
    $flow = ApprovalFlow::query()->create([
        'request_type' => RequestType::Leave, 'department_id' => $org->department->id, 'name' => 'SS cepat',
    ]);
    $flow->steps()->create(['sequence' => 1, 'approver_type' => ApproverType::User, 'user_id' => $org->manager->id]);
    Department::factory()->create();

    $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())
        ->assertCreated()
        ->assertJsonCount(1, 'data.steps')
        ->assertJsonPath('data.steps.0.label', $org->manager->name);

    expect(app(ApprovalService::class)->pendingFor($org->manager)->count())->toBe(1)
        ->and(app(ApprovalService::class)->pendingFor($org->supervisor)->count())->toBe(0);
});

it('routes overtime to the manager of the same division', function () {
    $org = $this->org;
    $otherManager = employeeAccount([
        'position_id' => $org->manager->employee->position_id,
        'department_id' => Department::factory()->create()->id,
    ]);

    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
        'work_date' => '2026-12-09', 'start_time' => '17:30', 'end_time' => '19:30', 'reason' => 'Pengawalan tambahan',
    ])->assertCreated()->json('data.id');

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/overtime/{$id}/approve")->assertOk();

    $service = app(ApprovalService::class);
    expect($service->pendingFor($org->manager)->count())->toBe(1)
        ->and($service->pendingFor($otherManager)->count())->toBe(0);
});

it('lets the requester cancel only before anyone approved', function () {
    $org = $this->org;
    $first = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())->json('data.id');

    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/leave-requests/{$first}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    $second = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())
        ->assertCreated()->json('data.id');
    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/leave/{$second}/approve")->assertOk();

    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/leave-requests/{$second}/cancel")
        ->assertUnprocessable()->assertJsonPath('reason', 'not_editable');
    $this->actingAs($org->employee, 'sanctum')->putJson("/api/v1/leave-requests/{$second}", annualLeavePayload(['reason' => 'ubah']))
        ->assertUnprocessable();
});

it('ignores a second approval of the same step', function () {
    $org = $this->org;
    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/leave-requests', annualLeavePayload())->json('data.id');
    $service = app(ApprovalService::class);

    $service->approve(LeaveRequest::find($id), $org->supervisor);

    expect(fn () => $service->approve(LeaveRequest::find($id), $org->supervisor))->toThrow(ApprovalException::class)
        ->and(LeaveRequest::find($id)->approvalSteps->where('status', ApprovalStepStatus::Approved)->count())->toBe(1);
});
