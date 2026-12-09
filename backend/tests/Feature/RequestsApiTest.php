<?php

use App\Domain\Approvals\ApprovalService;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Resignation;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-09 09:00:00');
    $this->org = makeRequestOrg();
});

function leaveTypeId(string $code): int
{
    return LeaveType::query()->where('code', $code)->value('id');
}

/**
 * Setujui semua langkah pengajuan memakai superadmin.
 */
function approveFully(Model $request): void
{
    $admin = User::query()->whereHas('roles', fn ($query) => $query->where('name', User::ROLE_SUPERADMIN))->first()
        ?? makePanelUser(User::ROLE_SUPERADMIN);

    while ($request->refresh()->status === RequestStatus::Pending) {
        app(ApprovalService::class)->approve($request, $admin);
    }
}

describe('izin & cuti', function () {
    it('does not count national holidays and lists the leave types', function () {
        Holiday::query()->create(['date' => '2026-12-25', 'name' => 'Natal']);

        $this->actingAs($this->org->employee, 'sanctum')->getJson('/api/v1/leave-types')
            ->assertOk()->assertJsonFragment(['code' => 'CUTI_TAHUNAN', 'uses_leave_balance' => true]);

        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('CUTI_TAHUNAN'),
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-26',
            'reason' => 'Libur akhir tahun',
        ])->assertCreated()->assertJsonPath('data.details.days', 2);
    });

    it('refuses annual leave before twelve months of service', function () {
        $newcomer = employeeAccount(['join_date' => '2026-06-01', 'supervisor_id' => $this->org->supervisor->employee_id]);

        $this->actingAs($newcomer, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('CUTI_TAHUNAN'),
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'reason' => 'Cuti',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_date');

        $this->actingAs($newcomer, 'sanctum')->getJson('/api/v1/leave-balance?year=2026')
            ->assertJsonPath('data.entitlement', 0)
            ->assertJsonPath('data.eligible_from', '2027-06-01');
        $this->actingAs($newcomer, 'sanctum')->getJson('/api/v1/leave-balance?year=2027')
            ->assertJsonPath('data.entitlement', 12);
    });

    it('limits annual leave to the remaining balance including HR adjustments', function () {
        $employee = $this->org->employee;
        $payload = ['leave_type_id' => leaveTypeId('CUTI_TAHUNAN'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-22', 'reason' => 'Pulang kampung'];

        $this->actingAs($employee, 'sanctum')->postJson('/api/v1/leave-requests', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        LeaveBalance::query()->create(['employee_id' => $employee->employee_id, 'year' => 2026, 'adjustment_days' => 1, 'note' => 'Kompensasi']);

        $this->actingAs($employee, 'sanctum')->postJson('/api/v1/leave-requests', $payload)->assertCreated();
        $this->actingAs($employee, 'sanctum')->getJson('/api/v1/leave-balance?year=2026')
            ->assertJsonPath('data.pending', 13)
            ->assertJsonPath('data.remaining', 0);
        $this->actingAs($employee, 'sanctum')->getJson('/api/v1/leave-balance?year=2027')
            ->assertJsonPath('data.remaining', 12);
    });

    it('rejects overlapping requests, old backdates, and missing attachments', function () {
        $employee = $this->org->employee;
        $leave = fn (array $overrides) => $this->actingAs($employee, 'sanctum')->postJson('/api/v1/leave-requests', array_merge([
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'reason' => 'Urusan',
        ], $overrides));

        $leave([])->assertCreated();
        $leave(['start_date' => '2026-12-11', 'end_date' => '2026-12-12'])->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $leave(['start_date' => '2026-11-20', 'end_date' => '2026-11-20'])->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $leave(['leave_type_id' => leaveTypeId('SAKIT'), 'start_date' => '2026-12-08', 'end_date' => '2026-12-08'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachment');

        $this->actingAs($employee, 'sanctum')->post('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('SAKIT'), 'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'reason' => 'Demam',
            'attachment' => UploadedFile::fake()->create('surat-dokter.pdf', 300, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.attachment_url', fn (string $url) => str_contains($url, '/attachment'));
    });

    it('blocks check-in on a day covered by approved leave', function () {
        $employee = $this->org->employee;
        $shift = Shift::factory()->create();
        $employee->employee->area->shifts()->attach($shift);

        $request = LeaveRequest::query()->create([
            'employee_id' => $employee->employee_id, 'leave_type_id' => leaveTypeId('SAKIT'),
            'start_date' => '2026-12-09', 'end_date' => '2026-12-09', 'days' => 1, 'reason' => 'Sakit',
        ]);
        app(ApprovalService::class)->submit($request);
        approveFully($request);

        expect(Attendance::query()->where('employee_id', $employee->employee_id)->value('status'))->toBe(AttendanceStatus::Sakit);

        $area = $employee->employee->area;
        $this->actingAs($employee, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload([
            'shift_id' => $shift->id, 'latitude' => $area->latitude, 'longitude' => $area->longitude,
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('reason', 'on_leave');
    });

    it('keeps a day that already has a check-in when leave is approved', function () {
        $employee = $this->org->employee;
        Attendance::factory()->create([
            'employee_id' => $employee->employee_id, 'work_date' => '2026-12-09', 'status' => AttendanceStatus::Hadir,
            'check_in_at' => '2026-12-09 07:55:00',
        ]);
        $id = $this->actingAs($employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-09', 'end_date' => '2026-12-10', 'reason' => 'Urusan',
        ])->assertCreated()->json('data.id');

        approveFully(LeaveRequest::find($id));

        expect(Attendance::query()->whereDate('work_date', '2026-12-09')->value('status'))->toBe(AttendanceStatus::Hadir)
            ->and(Attendance::query()->whereDate('work_date', '2026-12-10')->value('status'))->toBe(AttendanceStatus::Izin);
    });
});

describe('lembur', function () {
    it('applies the 4 hours per workday limit but not on rest days', function () {
        $employee = $this->org->employee;
        $overtime = fn (array $data) => $this->actingAs($employee, 'sanctum')->postJson('/api/v1/overtime-requests', [...$data, 'reason' => 'Pengamanan event']);

        $overtime(['work_date' => '2026-12-09', 'start_time' => '17:30', 'end_time' => '20:30'])
            ->assertCreated()
            ->assertJsonPath('data.details.day_type', 'workday')
            ->assertJsonPath('data.details.minutes', 180)
            ->assertJsonPath('data.details.multipliers.0.multiplier', 1.5);
        $overtime(['work_date' => '2026-12-09', 'start_time' => '21:00', 'end_time' => '22:30'])
            ->assertUnprocessable()->assertJsonValidationErrors('end_time');
        $overtime(['work_date' => '2026-12-09', 'start_time' => '18:00', 'end_time' => '19:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_time');

        $overtime(['work_date' => '2026-12-13', 'start_time' => '08:00', 'end_time' => '18:00'])
            ->assertCreated()
            ->assertJsonPath('data.details.day_type', 'rest_day')
            ->assertJsonPath('data.details.hours_label', '10');
    });

    it('applies the 18 hours per week limit for workday overtime', function () {
        $employee = $this->org->employee;
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'] as $date) {
            $this->actingAs($employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
                'work_date' => $date, 'start_time' => '18:00', 'end_time' => '22:00', 'reason' => 'Patroli',
            ])->assertCreated();
        }

        $this->actingAs($employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
            'work_date' => '2026-12-11', 'start_time' => '18:00', 'end_time' => '21:00', 'reason' => 'Patroli',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_time');

        expect(OvertimeRequest::count())->toBe(4);
    });

    it('handles overtime past midnight', function () {
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
            'work_date' => '2026-12-09', 'start_time' => '22:00', 'end_time' => '01:00', 'reason' => 'Jaga malam',
        ])->assertCreated()->assertJsonPath('data.details.minutes', 180);
    });
});

describe('resign', function () {
    it('deactivates the employee after the last working day', function () {
        $employee = $this->org->employee;
        $employee->createToken('mobile');

        $response = $this->actingAs($employee, 'sanctum')->postJson('/api/v1/resignations', [
            'last_working_date' => '2026-12-20', 'reason' => 'Melanjutkan studi',
        ])->assertCreated();
        expect($response->json('warning'))->toContain('30 hari');

        $resignation = Resignation::find($response->json('data.id'));
        approveFully($resignation);

        expect($employee->employee->refresh()->is_active)->toBeTrue();

        $this->travelTo('2026-12-21 00:15:00');
        $this->artisan('zguard:apply-resignations')->assertSuccessful();

        expect($employee->employee->refresh()->is_active)->toBeFalse()
            ->and($employee->refresh()->is_active)->toBeFalse()
            ->and($employee->tokens()->count())->toBe(0)
            ->and($resignation->refresh()->applied_at)->not->toBeNull();
    });

    it('refuses a last working day in the past from the app', function () {
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/resignations', [
            'last_working_date' => '2026-12-01', 'reason' => 'x',
        ])->assertUnprocessable()->assertJsonValidationErrors('last_working_date');
    });
});

describe('koreksi absensi', function () {
    it('creates the missing attendance with late minutes when approved', function () {
        $employee = $this->org->employee;
        $shift = Shift::factory()->create(['start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 5]);

        $id = $this->actingAs($employee, 'sanctum')->postJson('/api/v1/attendance-corrections', [
            'work_date' => '2026-12-08', 'requested_status' => 'hadir', 'shift_id' => $shift->id,
            'requested_check_in' => '08:20', 'requested_check_out' => '17:05', 'reason' => 'HP mati, lupa absen',
        ])->assertCreated()->json('data.id');

        approveFully(AttendanceCorrection::find($id));

        $attendance = Attendance::query()->whereDate('work_date', '2026-12-08')->first();
        expect($attendance->status)->toBe(AttendanceStatus::Terlambat)
            ->and($attendance->late_minutes)->toBe(20)
            ->and($attendance->check_out_at->format('H:i'))->toBe('17:05')
            ->and($attendance->note)->toContain("Koreksi #{$id}");
    });

    it('fixes only the check-out time of an existing attendance', function () {
        $employee = $this->org->employee;
        $shift = Shift::factory()->create(['start_time' => '08:00:00', 'end_time' => '17:00:00']);
        $attendance = Attendance::factory()->create([
            'employee_id' => $employee->employee_id, 'work_date' => '2026-12-08', 'shift_id' => $shift->id,
            'check_in_at' => '2026-12-08 07:50:00', 'check_out_at' => null, 'status' => AttendanceStatus::Hadir,
        ]);

        $id = $this->actingAs($employee, 'sanctum')->postJson('/api/v1/attendance-corrections', [
            'work_date' => '2026-12-08', 'requested_status' => 'hadir', 'requested_check_out' => '17:10', 'reason' => 'Lupa absen pulang',
        ])->assertCreated()->json('data.id');

        approveFully(AttendanceCorrection::find($id));

        $attendance->refresh();
        expect($attendance->check_in_at->format('H:i'))->toBe('07:50')
            ->and($attendance->check_out_at->format('H:i'))->toBe('17:10')
            ->and($attendance->status)->toBe(AttendanceStatus::Hadir);
    });

    it('rejects future dates and leave statuses', function () {
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/attendance-corrections', [
            'work_date' => '2026-12-10', 'requested_status' => 'hadir', 'requested_check_in' => '08:00', 'reason' => 'x',
        ])->assertUnprocessable()->assertJsonValidationErrors('work_date');

        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/attendance-corrections', [
            'work_date' => '2026-12-08', 'requested_status' => 'sakit', 'reason' => 'x',
        ])->assertUnprocessable()->assertJsonValidationErrors('requested_status');
    });
});

describe('akses & notifikasi', function () {
    it('shows attachments only to the requester and the approvers', function () {
        $id = $this->actingAs($this->org->employee, 'sanctum')->post('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('SAKIT'), 'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'reason' => 'Demam',
            'attachment' => UploadedFile::fake()->image('surat.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->org->employee, 'sanctum')->get("/api/v1/requests/leave/{$id}/attachment")->assertOk();
        $this->actingAs($this->org->supervisor, 'sanctum')->get("/api/v1/requests/leave/{$id}/attachment")->assertOk();
        $this->actingAs($this->org->peer, 'sanctum')->get("/api/v1/requests/leave/{$id}/attachment")->assertNotFound();
        $this->actingAs($this->org->peer, 'sanctum')->getJson("/api/v1/leave-requests/{$id}")->assertNotFound();
    });

    it('lists and marks notifications as read', function () {
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'reason' => 'Urusan bank',
        ])->assertCreated();

        $this->actingAs($this->org->supervisor, 'sanctum')->getJson('/api/v1/home')
            ->assertJsonPath('pending_approvals', 1)
            ->assertJsonPath('is_approver', true)
            ->assertJsonPath('unread_notifications', 1);

        $this->actingAs($this->org->supervisor, 'sanctum')->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.kind', 'approval_requested')
            ->assertJsonPath('data.0.request_type', 'leave')
            ->assertJsonPath('meta.unread', 1);

        $this->actingAs($this->org->supervisor, 'sanctum')->postJson('/api/v1/notifications/read')
            ->assertOk()->assertJsonPath('unread', 0);

        $this->actingAs($this->org->peer, 'sanctum')->getJson('/api/v1/home')->assertJsonPath('is_approver', false);
    });

    it('sends a push notification through FCM when configured', function () {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        config([
            'services.fcm.project_id' => 'zguard-demo',
            'services.fcm.credentials' => json_encode(['client_email' => 'push@zguard-demo.iam.gserviceaccount.com', 'private_key' => $privateKey]),
        ]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token-123', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/zguard-demo/messages/1']),
        ]);

        $this->actingAs($this->org->supervisor, 'sanctum')->putJson('/api/v1/me/device-token', ['token' => 'device-abc'])->assertOk();
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'reason' => 'Urusan bank',
        ])->assertCreated();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com/v1/projects/zguard-demo/messages:send')
            && $request->hasHeader('Authorization', 'Bearer token-123')
            && $request['message']['token'] === 'device-abc'
            && $request['message']['data']['request_type'] === 'leave');
    });

    it('skips push silently when FCM is not configured', function () {
        Http::fake();
        $this->org->supervisor->update(['fcm_token' => 'device-abc']);

        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'reason' => 'Urusan bank',
        ])->assertCreated();

        Http::assertNothingSent();
        expect($this->org->supervisor->notifications()->where('type', ApprovalRequested::class)->count())->toBe(1);
    });

    it('keeps requests inside their own company', function () {
        $this->actingAs($this->org->employee, 'sanctum')->postJson('/api/v1/leave-requests', [
            'leave_type_id' => leaveTypeId('IZIN_PRIBADI'), 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'reason' => 'Urusan bank',
        ])->assertCreated();

        $other = $this->createTenantFromTemplate('other');

        expect($other->run(fn (): int => LeaveRequest::query()->count()))->toBe(0)
            ->and($this->tenant->run(fn (): int => LeaveRequest::query()->count()))->toBe(1);
    });
});
