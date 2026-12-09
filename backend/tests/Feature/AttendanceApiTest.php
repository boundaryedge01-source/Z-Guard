<?php

use App\Models\Attendance;
use App\Models\AttendanceRejection;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

it('checks in on time inside the radius and stores a watermarked selfie', function () {
    $user = makeEmployeeUser();
    $shift = Shift::first();
    $this->travelTo('2026-12-09 07:55:00');

    $response = $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $shift->id]), ['Accept' => 'application/json']);

    $response->assertCreated()->assertJsonPath('data.status', 'hadir')->assertJsonPath('data.late_minutes', 0);

    $attendance = Attendance::first();
    expect($attendance->work_date->toDateString())->toBe('2026-12-09')
        ->and($attendance->check_in_distance_m)->toBeLessThan(100);
    Storage::disk('local')->assertExists($attendance->check_in_photo);
});

it('marks the employee late after the tolerance', function () {
    $user = makeEmployeeUser(['late_tolerance_minutes' => 5]);
    $this->travelTo('2026-12-09 08:12:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'terlambat')
        ->assertJsonPath('data.late_minutes', 12);
});

it('keeps status hadir within the tolerance', function () {
    $user = makeEmployeeUser(['late_tolerance_minutes' => 15]);
    $this->travelTo('2026-12-09 08:10:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'hadir');
});

it('rejects check-in outside the area radius and logs it', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload([
            'shift_id' => Shift::first()->id,
            'latitude' => -6.2950,
        ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'outside_radius');

    expect(Attendance::count())->toBe(0)
        ->and(AttendanceRejection::first()->reason)->toBe('outside_radius');
});

it('rejects a mock location', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload([
            'shift_id' => Shift::first()->id,
            'is_mock_location' => true,
        ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'mock_location');

    expect(AttendanceRejection::first()->is_mock_location)->toBeTrue();
});

it('rejects a second check-in on the same day', function () {
    $user = makeEmployeeUser();
    $shift = Shift::first();
    $this->travelTo('2026-12-09 07:55:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $shift->id]), ['Accept' => 'application/json'])->assertCreated();

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $shift->id]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'already_checked_in');
});

it('rejects check-in long before the shift opens', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 04:00:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'outside_shift_window');
});

it('rejects a shift that is not assigned to the area', function () {
    $user = makeEmployeeUser();
    $other = Shift::factory()->create(['name' => 'Lain']);
    $this->travelTo('2026-12-09 07:55:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $other->id]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'shift_not_allowed');
});

it('rejects check-out without a check-in', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 17:35:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-out', attendancePayload(), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'not_checked_in');
});

it('records early leave on check-out', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])->assertCreated();

    $this->travelTo('2026-12-09 17:00:00');
    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-out', attendancePayload(), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.early_leave_minutes', 30);
});

it('handles a night shift that crosses midnight', function () {
    $user = makeEmployeeUser(['name' => 'CMO Malam', 'start_time' => '20:00:00', 'end_time' => '08:00:00']);
    $shift = Shift::first();

    $this->travelTo('2026-12-09 19:50:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $shift->id]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.work_date', '2026-12-09');

    $this->travelTo('2026-12-10 08:05:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-out', attendancePayload(), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.work_date', '2026-12-09')
        ->assertJsonPath('data.early_leave_minutes', 0);

    expect(Attendance::count())->toBe(1);
});

it('assigns a late night check-in after midnight to the previous work date', function () {
    $user = makeEmployeeUser(['name' => 'CMO Malam', 'start_time' => '20:00:00', 'end_time' => '08:00:00']);
    $this->travelTo('2026-12-10 00:30:00');

    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.work_date', '2026-12-09')
        ->assertJsonPath('data.status', 'terlambat')
        ->assertJsonPath('data.late_minutes', 270);
});

it('returns home data with the monthly summary', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 08:20:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])->assertCreated();

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonPath('greeting', 'Selamat Pagi')
        ->assertJsonPath('can_check_in', false)
        ->assertJsonPath('can_check_out', true)
        ->assertJsonPath('summary.hadir', 1)
        ->assertJsonPath('summary.terlambat', 1)
        ->assertJsonCount(1, 'last_week');
});

it('suggests the current shift for today', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:30:00');

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/shifts/today')
        ->assertOk()
        ->assertJsonPath('suggested_shift_id', Shift::first()->id)
        ->assertJsonCount(1, 'data');
});

it('lists history and serves the selfie only to its owner', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');
    $this->actingAs($user, 'sanctum')->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])->assertCreated();
    $attendance = Attendance::first();

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/attendances?from=2026-12-01&to=2026-12-31')
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->actingAs($user, 'sanctum')->get("/api/v1/attendances/{$attendance->id}/photo/in")->assertOk();

    $other = User::factory()->create([
        'employee_id' => Employee::factory()->create()->id,
    ]);
    $this->actingAs($other, 'sanctum')->get("/api/v1/attendances/{$attendance->id}/photo/in")->assertForbidden();
});
