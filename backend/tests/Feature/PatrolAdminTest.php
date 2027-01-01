<?php

use App\Domain\Patrol\PatrolPlanner;
use App\Enums\PostReportStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\Areas\Pages\EditArea;
use App\Filament\Resources\PatrolCheckpoints\Pages\ManagePatrolCheckpoints;
use App\Filament\Resources\PatrolRounds\Pages\ListPatrolRounds;
use App\Filament\Resources\PostReports\Pages\ViewPostReport;
use App\Filament\Resources\SupplyRequests\Pages\ViewSupplyRequest;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PostReport;
use App\Models\Shift;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Notifications\PostReportNotification;
use App\Notifications\SupplyShipped;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
});

it('saves the number of patrol rounds per shift on the area form', function () {
    $this->actingAs(makePanelUser(User::ROLE_SUPERADMIN));
    $area = Area::factory()->create();
    $day = Shift::factory()->create(['name' => 'CMO Pagi', 'start_time' => '07:00:00', 'end_time' => '19:00:00']);
    $night = Shift::factory()->create(['name' => 'CMO Malam', 'start_time' => '19:00:00', 'end_time' => '07:00:00']);

    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->set('data.shift_schedule', [
            'a' => ['shift_id' => $day->id, 'patrol_rounds' => 3],
            'b' => ['shift_id' => $night->id, 'patrol_rounds' => 4],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(PatrolPlanner::roundsFor($area->id, $day->id))->toBe(3)
        ->and(PatrolPlanner::roundsFor($area->id, $night->id))->toBe(4);

    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->assertSet('data.shift_schedule', fn (array $items): bool => collect($items)->pluck('patrol_rounds', 'shift_id')->all() == [$day->id => 3, $night->id => 4])
        ->set('data.shift_schedule', ['a' => ['shift_id' => $day->id, 'patrol_rounds' => 2]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($area->shifts()->pluck('shifts.id')->all())->toBe([$day->id])
        ->and(PatrolPlanner::roundsFor($area->id, $day->id))->toBe(2);
});

it('prints checkpoint QR codes as a pdf and can invalidate a code', function () {
    $admin = makePanelUser(User::ROLE_ADMIN_HR);
    $area = Area::factory()->create(['name' => 'Head Office']);
    $north = PatrolCheckpoint::query()->create(['area_id' => $area->id, 'name' => 'Tembok Utara', 'sort_order' => 1]);
    PatrolCheckpoint::query()->create(['area_id' => $area->id, 'name' => 'Tembok Timur', 'sort_order' => 2]);

    $this->actingAs($admin)->get('/admin/patrol-qr?area='.$area->id)
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get('/admin/patrol-qr?ids=999999')->assertNotFound();
    $this->actingAs(makeEmployeeUser())->get('/admin/patrol-qr')->assertForbidden();

    $oldCode = $north->code;
    $this->actingAs($admin);
    Livewire::test(ManagePatrolCheckpoints::class)
        ->assertCanSeeTableRecords([$north])
        ->callAction(TestAction::make('regenerate')->table($north));

    expect($north->refresh()->code)->not->toBe($oldCode)->toHaveLength(32);
});

it('keeps supervisors to their own team in the patrol history', function () {
    $org = makeRequestOrg();
    $other = employeeAccount();
    $area = Area::factory()->create();
    $shift = Shift::factory()->create();

    $roundFor = function (User $user) use ($area, $shift): PatrolRound {
        $attendance = Attendance::factory()->create(['employee_id' => $user->employee_id, 'area_id' => $area->id, 'shift_id' => $shift->id]);

        return PatrolRound::query()->create([
            'attendance_id' => $attendance->id, 'employee_id' => $user->employee_id, 'area_id' => $area->id, 'shift_id' => $shift->id,
            'work_date' => now()->toDateString(), 'round_no' => 1, 'rounds_total' => 1,
            'window_start' => now()->subHour(), 'window_end' => now()->addHour(), 'checkpoints_total' => 2,
        ]);
    };
    $mine = $roundFor($org->employee);
    $theirs = $roundFor($other);

    $this->actingAs($org->supervisor);
    Livewire::test(ListPatrolRounds::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
    $this->get('/admin/patrol-rounds/'.$mine->id)->assertOk();
    $this->get('/admin/patrol-rounds/'.$theirs->id)->assertNotFound();
});

it('lets the supervisor command and close a finding from the web', function () {
    Notification::fake();
    $org = makeRequestOrg();
    $report = PostReport::query()->create([
        'kind' => 'finding', 'employee_id' => $org->employee->employee_id, 'user_id' => $org->employee->id,
        'audience' => 'supervisor', 'title' => 'Jejak sepatu di tembok timur', 'body' => 'Ada jejak kaki sepatu di sisi tembok timur.',
    ]);

    $this->actingAs($org->supervisor)->get('/admin/post-reports/'.$report->id)->assertOk()->assertSee('Jejak sepatu di tembok timur');

    Livewire::test(ViewPostReport::class, ['record' => $report->getRouteKey()])
        ->callAction('reply', ['body' => 'Periksa area belakang, foto hasilnya.'])
        ->assertHasNoActionErrors();

    expect($report->refresh()->status)->toBe(PostReportStatus::InProgress)
        ->and($report->replies()->first()->body)->toBe('Periksa area belakang, foto hasilnya.');
    Notification::assertSentTo($org->employee, PostReportNotification::class);

    Livewire::test(ViewPostReport::class, ['record' => $report->getRouteKey()])
        ->callAction('close', ['note' => 'Sudah dicek, aman.'])
        ->assertActionHidden('reply');

    expect($report->refresh()->status)->toBe(PostReportStatus::Closed);

    $this->actingAs(employeeAccount([], [User::ROLE_SUPERVISOR]))->get('/admin/post-reports/'.$report->id)->assertNotFound();
});

it('marks an approved supply request as shipped from the web', function () {
    Notification::fake();
    $org = makeRequestOrg();
    $supply = SupplyRequest::query()->create([
        'employee_id' => $org->employee->employee_id, 'item_name' => 'Baterai senter AA', 'quantity' => 4, 'unit' => 'buah',
        'reason' => 'Senter pos depan mati.', 'submitted_by' => $org->employee->id,
    ]);
    $supply->forceFill(['status' => RequestStatus::Approved, 'decided_at' => now()])->save();

    $this->actingAs($org->hr);
    Livewire::test(ViewSupplyRequest::class, ['record' => $supply->getRouteKey()])
        ->assertActionVisible('ship')
        ->callAction('ship', ['note' => 'Dibawa kurir kantor sore ini'])
        ->assertActionHidden('ship');

    expect($supply->refresh()->shipped_at)->not->toBeNull()
        ->and($supply->shipping_note)->toBe('Dibawa kurir kantor sore ini');
    Notification::assertSentTo($org->employee, SupplyShipped::class);
});

it('hides patrol admin from accounts without patrol permissions', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_PAYROLL));

    $this->get('/admin/patrol-rounds')->assertForbidden();
    $this->get('/admin/patrol-checkpoints')->assertForbidden();
    $this->get('/admin/post-reports')->assertForbidden();
    expect(DB::table('patrol_rounds')->count())->toBe(0);
});
