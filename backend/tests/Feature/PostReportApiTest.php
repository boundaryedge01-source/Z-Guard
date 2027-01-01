<?php

use App\Enums\PostReportStatus;
use App\Models\Area;
use App\Models\PatrolCheckpoint;
use App\Models\PostReport;
use App\Models\Shift;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Notifications\PostReportNotification;
use App\Notifications\SupplyShipped;
use App\Notifications\SupplyToShip;
use Database\Seeders\ApprovalFlowSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Pos dengan dua petugas (employee, peer) dan Danru sebagai atasan, plus satu petugas di pos lain.
 */
function makePostOrg(): object
{
    $org = makeRequestOrg();
    $org->area = Area::factory()->create(['name' => 'Pos Depan HO']);
    $org->employee->employee->update(['area_id' => $org->area->id]);
    $org->peer->employee->update(['area_id' => $org->area->id]);
    $org->outsider = employeeAccount(['area_id' => Area::factory()->create()->id]);

    return $org;
}

it('sends an all-post report to everyone at the post and the supervisor, but not other posts', function () {
    Notification::fake();
    $org = makePostOrg();

    $this->actingAs($org->employee, 'sanctum')->post('/api/v1/reports', [
        'kind' => 'info',
        'audience' => 'all_post',
        'title' => 'Paket atas nama Pak Hendra',
        'body' => 'Paket dari kurir JNE dititipkan di pos depan.',
        'photo' => UploadedFile::fake()->image('paket.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.audience', 'all_post')
        ->assertJsonPath('message', 'Laporan terkirim ke semua petugas pos dan atasan.');

    Notification::assertSentTo([$org->peer, $org->supervisor], PostReportNotification::class);
    Notification::assertNotSentTo([$org->employee, $org->outsider, $org->hr], PostReportNotification::class);

    $report = PostReport::query()->first();
    $this->actingAs($org->peer, 'sanctum')->getJson('/api/v1/reports')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($org->peer, 'sanctum')->get("/api/v1/reports/{$report->id}/photo")->assertOk();
    $this->actingAs($org->outsider, 'sanctum')->getJson('/api/v1/reports')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($org->outsider, 'sanctum')->getJson("/api/v1/reports/{$report->id}")->assertNotFound();
});

it('keeps a supervisor-only report away from the other guards', function () {
    Notification::fake();
    $org = makePostOrg();

    $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/reports', [
        'kind' => 'info', 'audience' => 'supervisor', 'title' => 'Izin tukar jadwal', 'body' => 'Minta tukar shift dengan rekan.',
    ])->assertCreated();

    Notification::assertSentTo($org->supervisor, PostReportNotification::class);
    Notification::assertNotSentTo($org->peer, PostReportNotification::class);
    $this->actingAs($org->peer, 'sanctum')->getJson('/api/v1/reports')->assertJsonCount(0, 'data');
    $this->actingAs($org->supervisor, 'sanctum')->getJson('/api/v1/reports')->assertJsonCount(1, 'data');
});

it('turns a patrol anomaly into a finding with a command and follow-up loop', function () {
    Notification::fake();
    $org = makePostOrg();
    $area = $org->area;
    $area->update(['latitude' => -6.2915, 'longitude' => 106.8075, 'radius_m' => 100]);
    $shift = Shift::factory()->create(['start_time' => '07:00:00', 'end_time' => '19:00:00']);
    $area->shifts()->attach($shift, ['patrol_rounds' => 3]);
    $checkpoint = PatrolCheckpoint::query()->create(['area_id' => $area->id, 'name' => 'Tembok Timur']);

    $this->travelTo('2026-12-09 06:55:00');
    $this->actingAs($org->employee, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => $shift->id]), ['Accept' => 'application/json'])
        ->assertCreated();

    $this->travelTo('2026-12-09 08:00:00');
    $this->actingAs($org->employee, 'sanctum')->post('/api/v1/patrol/scan', [
        'code' => $checkpoint->qrPayload(),
        'latitude' => -6.29155, 'longitude' => 106.80755,
        'photo' => UploadedFile::fake()->image('jejak.jpg'),
        'is_anomaly' => '1',
        'note' => 'Ada jejak kaki sepatu di sisi tembok timur',
    ], ['Accept' => 'application/json'])->assertCreated();

    $finding = PostReport::query()->firstOrFail();
    expect($finding->kind->value)->toBe('finding')
        ->and($finding->title)->toBe('Kejanggalan di Tembok Timur')
        ->and($finding->photo_path)->not->toBeNull();
    Notification::assertSentTo($org->supervisor, PostReportNotification::class, fn ($n) => $n->kind === 'report_created');
    Notification::assertNotSentTo($org->peer, PostReportNotification::class);

    // Beranda: Danru punya tim dan melihat 1 temuan terbuka; petugas di pos lain tidak.
    $this->actingAs($org->supervisor, 'sanctum')->getJson('/api/v1/home')
        ->assertJsonPath('has_team', true)->assertJsonPath('open_findings', 1);
    $this->actingAs($org->outsider, 'sanctum')->getJson('/api/v1/home')
        ->assertJsonPath('has_team', false)->assertJsonPath('open_findings', 0);

    // Danru memberi perintah.
    $this->actingAs($org->supervisor, 'sanctum')->getJson("/api/v1/reports/{$finding->id}")
        ->assertJsonPath('data.can_command', true)->assertJsonPath('data.from_patrol', true);
    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/reports/{$finding->id}/replies", ['body' => 'Periksa area belakang, foto hasilnya.'])
        ->assertCreated()->assertJsonPath('data.replies.0.kind', 'command')->assertJsonPath('data.status', 'in_progress');
    Notification::assertSentTo($org->employee, PostReportNotification::class, fn ($n) => $n->kind === 'report_reply');

    // Petugas menindaklanjuti.
    $this->actingAs($org->employee, 'sanctum')->post("/api/v1/reports/{$finding->id}/replies", [
        'body' => 'Sudah diperiksa, pagar belakang aman.', 'photo' => UploadedFile::fake()->image('aman.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.replies.1.kind', 'follow_up');

    // Petugas tidak bisa menutup; Danru bisa.
    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/reports/{$finding->id}/close")->assertForbidden();
    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/reports/{$finding->id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
    expect($finding->refresh()->status)->toBe(PostReportStatus::Closed);

    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/reports/{$finding->id}/replies", ['body' => 'Tambahan'])->assertStatus(422);
});

it('routes a supply request through the supervisor, then shipping and receiving', function () {
    Notification::fake();
    $org = makePostOrg();

    $response = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/supply-requests', [
        'item_name' => 'Baterai senter AA', 'quantity' => 4, 'unit' => 'buah', 'reason' => 'Senter pos depan mati.',
    ])->assertCreated()->assertJsonPath('data.type', 'supply_request')->assertJsonPath('data.summary', 'Baterai senter AA × 4 buah');
    $id = $response->json('data.id');

    $this->actingAs($org->supervisor, 'sanctum')->getJson('/api/v1/approvals')->assertOk()->assertJsonPath('data.0.type', 'supply_request');
    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/supply-requests/{$id}/shipped")->assertStatus(422);

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/supply_request/{$id}/approve")->assertOk();
    expect(SupplyRequest::query()->find($id)->status->value)->toBe('approved');
    Notification::assertSentTo($org->hr, SupplyToShip::class);

    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/supply-requests/{$id}/received")->assertStatus(422);
    $this->actingAs($org->peer, 'sanctum')->postJson("/api/v1/supply-requests/{$id}/shipped")->assertNotFound();

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/supply-requests/{$id}/shipped", ['note' => 'Dibawa kurir kantor'])
        ->assertOk()->assertJsonPath('data.details.delivery_status', 'shipped');
    Notification::assertSentTo($org->employee, SupplyShipped::class);

    $this->actingAs($org->employee, 'sanctum')->getJson("/api/v1/supply-requests/{$id}")->assertJsonPath('data.details.can_mark_received', true);
    $this->actingAs($org->employee, 'sanctum')->postJson("/api/v1/supply-requests/{$id}/received")
        ->assertOk()->assertJsonPath('data.details.delivery_status', 'received');
});

it('adds the supply flow and permissions to companies created before this feature', function () {
    (new RoleSeeder)->run();
    DB::table('approval_flows')->where('request_type', 'supply_request')->delete();
    (new ApprovalFlowSeeder)->run();

    expect(DB::table('approval_flows')->where('request_type', 'supply_request')->count())->toBe(1)
        ->and(User::factory()->create()->assignRole(User::ROLE_SUPERVISOR)->can('reports.manage'))->toBeTrue();
});
