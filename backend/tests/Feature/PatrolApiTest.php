<?php

use App\Domain\Patrol\PatrolPlanner;
use App\Enums\PatrolRoundStatus;
use App\Models\Area;
use App\Models\Employee;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PatrolScan;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Satpam dengan shift 12 jam (07:00-19:00), 3 ronde, dan 4 titik patroli di areanya.
 *
 * @return object{user: User, area: Area, shift: Shift, checkpoints: Collection<int, PatrolCheckpoint>}
 */
function makePatrolGuard(int $rounds = 3): object
{
    $user = makeEmployeeUser(['name' => 'CMO Pagi', 'start_time' => '07:00:00', 'end_time' => '19:00:00']);
    $area = $user->employee->area;
    $shift = Shift::first();
    DB::table('area_shift')->where('area_id', $area->id)->update(['patrol_rounds' => $rounds]);

    $checkpoints = collect(['Tembok Utara', 'Tembok Timur', 'Tembok Selatan', 'Tembok Barat'])
        ->map(fn (string $name, int $index) => PatrolCheckpoint::query()->create([
            'area_id' => $area->id, 'name' => $name, 'sort_order' => $index + 1,
        ]));

    return (object) compact('user', 'area', 'shift', 'checkpoints');
}

function checkInGuard(object $guard, string $at = '2026-12-09 06:55:00'): void
{
    test()->travelTo($at);
    test()->actingAs($guard->user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $guard->shift->id]), ['Accept' => 'application/json'])
        ->assertCreated();
}

/**
 * @return array<string, mixed>
 */
function scanPayload(PatrolCheckpoint $checkpoint, array $overrides = []): array
{
    return array_merge([
        'code' => $checkpoint->qrPayload(),
        'latitude' => -6.29155,
        'longitude' => 106.80755,
        'photo' => UploadedFile::fake()->image('titik.jpg', 640, 480),
    ], $overrides);
}

it('splits a shift evenly into patrol windows, also across midnight', function () {
    $windows = PatrolPlanner::windows(CarbonImmutable::parse('2026-12-09 07:00'), CarbonImmutable::parse('2026-12-09 19:00'), 3);
    expect(array_map(fn (array $w): string => $w[0]->format('H:i').'-'.$w[1]->format('H:i'), $windows))
        ->toBe(['07:00-11:00', '11:00-15:00', '15:00-19:00']);

    $night = PatrolPlanner::windows(CarbonImmutable::parse('2026-12-09 19:00'), CarbonImmutable::parse('2026-12-10 07:00'), 3);
    expect($night[1][0]->format('d H:i'))->toBe('09 23:00')
        ->and($night[2][1]->format('d H:i'))->toBe('10 07:00');

    expect(PatrolPlanner::windows(CarbonImmutable::parse('2026-12-09 07:00'), CarbonImmutable::parse('2026-12-09 19:00'), 0))->toBe([]);
});

it('schedules the rounds when the guard checks in and lists them for today', function () {
    $guard = makePatrolGuard();
    checkInGuard($guard);

    expect(PatrolRound::query()->count())->toBe(3);

    $this->travelTo('2026-12-09 08:00:00');
    $this->actingAs($guard->user, 'sanctum')->getJson('/api/v1/patrol/today')
        ->assertOk()
        ->assertJsonPath('is_checked_in', true)
        ->assertJsonCount(3, 'rounds')
        ->assertJsonPath('rounds.0.status', 'berjalan')
        ->assertJsonPath('rounds.0.checkpoints_total', 4)
        ->assertJsonCount(4, 'rounds.0.checkpoints')
        ->assertJsonPath('rounds.1.status', 'menunggu')
        ->assertJsonPath('current_round_id', PatrolRound::query()->where('round_no', 1)->value('id'));
});

it('records a scan with photo and completes the round after every checkpoint', function () {
    $guard = makePatrolGuard();
    checkInGuard($guard);
    $this->travelTo('2026-12-09 08:00:00');

    foreach ($guard->checkpoints as $index => $checkpoint) {
        $this->actingAs($guard->user, 'sanctum')
            ->post('/api/v1/patrol/scan', scanPayload($checkpoint, ['note' => $index === 0 ? 'Aman' : null]), ['Accept' => 'application/json'])
            ->assertCreated();
        $this->travel(3)->minutes();
    }

    $round = PatrolRound::query()->where('round_no', 1)->first();
    expect($round->status)->toBe(PatrolRoundStatus::Done)
        ->and($round->scans_count)->toBe(4);

    $scan = PatrolScan::query()->first();
    expect($scan->note)->toBe('Aman');
    Storage::disk('local')->assertExists($scan->photo_path);

    $this->actingAs($guard->user, 'sanctum')->get("/api/v1/patrol/scans/{$scan->id}/photo")->assertOk();
});

it('rejects scans before check-in, from another area, twice in a round, or outside the round windows', function () {
    $guard = makePatrolGuard();
    $checkpoint = $guard->checkpoints->first();

    $this->travelTo('2026-12-09 06:50:00');
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'not_checked_in');

    checkInGuard($guard, '2026-12-09 06:55:00');
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'outside_round')->assertJsonPath('message', 'Belum waktunya patroli. Ronde 1 dimulai pukul 07:00.');

    $this->travelTo('2026-12-09 07:10:00');
    $otherArea = Area::factory()->create(['name' => 'Gudang Timur']);
    $foreign = PatrolCheckpoint::query()->create(['area_id' => $otherArea->id, 'name' => 'Pintu Gudang']);
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($foreign), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'wrong_area');

    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint, ['code' => 'bukan-qr-patroli']), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'unknown_qr');

    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'already_scanned');

    // Ronde berikutnya: titik yang sama boleh dipindai lagi.
    $this->travelTo('2026-12-09 11:30:00');
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])->assertCreated();

    // QR yang dibuat ulang: kode lama tidak berlaku.
    $oldPayload = $checkpoint->qrPayload();
    $checkpoint->regenerateCode();
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint, ['code' => $oldPayload]), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('reason', 'unknown_qr');
});

it('requires a note when the guard reports an anomaly', function () {
    $guard = makePatrolGuard();
    checkInGuard($guard);
    $this->travelTo('2026-12-09 08:00:00');

    $this->actingAs($guard->user, 'sanctum')
        ->post('/api/v1/patrol/scan', scanPayload($guard->checkpoints->first(), ['is_anomaly' => '1']), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('note');

    $this->actingAs($guard->user, 'sanctum')
        ->post('/api/v1/patrol/scan', scanPayload($guard->checkpoints->first(), ['is_anomaly' => '1', 'note' => 'Ada jejak kaki sepatu di sisi tembok']), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.has_anomaly', true);
});

it('closes past rounds as partial or missed', function () {
    $guard = makePatrolGuard();
    checkInGuard($guard);
    $this->travelTo('2026-12-09 08:00:00');
    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($guard->checkpoints->first()), ['Accept' => 'application/json'])->assertCreated();

    $this->travelTo('2026-12-09 16:00:00');
    $this->artisan('zguard:close-patrols')->assertSuccessful();

    expect(PatrolRound::query()->orderBy('round_no')->pluck('status')->map->value->all())
        ->toBe(['sebagian', 'terlewat', 'berjalan']);
});

it('lets the direct supervisor see the team rounds but not other employees', function () {
    $guard = makePatrolGuard();
    $danru = Employee::factory()->create(['nip' => 'A0100']);
    $guard->user->employee->update(['supervisor_id' => $danru->id]);
    $danruUser = User::factory()->create(['employee_id' => $danru->id, 'nip' => 'A0100']);
    $danruUser->assignRole(User::ROLE_PEGAWAI);
    checkInGuard($guard);

    $this->travelTo('2026-12-09 08:00:00');
    $this->actingAs($danruUser, 'sanctum')->getJson('/api/v1/patrol/team')
        ->assertOk()->assertJsonPath('team_size', 1)->assertJsonCount(3, 'rounds')
        ->assertJsonPath('rounds.0.employee.nip', 'A0225');

    $round = PatrolRound::query()->first();
    $this->actingAs($danruUser, 'sanctum')->getJson("/api/v1/patrol/rounds/{$round->id}")->assertOk();

    $stranger = User::factory()->create(['employee_id' => Employee::factory()->create()->id]);
    $stranger->assignRole(User::ROLE_PEGAWAI);
    $this->actingAs($stranger, 'sanctum')->getJson("/api/v1/patrol/rounds/{$round->id}")->assertNotFound();
});

it('checks a scanned QR before the photo without recording anything', function () {
    $guard = makePatrolGuard();
    $checkpoint = $guard->checkpoints->get(1);
    checkInGuard($guard);
    $this->travelTo('2026-12-09 08:00:00');

    $this->actingAs($guard->user, 'sanctum')->postJson('/api/v1/patrol/check', ['code' => $checkpoint->qrPayload()])
        ->assertOk()
        ->assertJsonPath('checkpoint.name', 'Tembok Timur')
        ->assertJsonPath('round.round_no', 1)
        ->assertJsonPath('round.rounds_total', 3)
        ->assertJsonPath('round.scans_count', 0);
    expect(PatrolScan::query()->count())->toBe(0);

    $this->actingAs($guard->user, 'sanctum')->postJson('/api/v1/patrol/check', ['code' => 'https://contoh.com/qr-lain'])
        ->assertStatus(422)->assertJsonPath('reason', 'unknown_qr');

    $this->actingAs($guard->user, 'sanctum')->post('/api/v1/patrol/scan', scanPayload($checkpoint), ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($guard->user, 'sanctum')->postJson('/api/v1/patrol/check', ['code' => $checkpoint->qrPayload()])
        ->assertStatus(422)->assertJsonPath('reason', 'already_scanned');
});
