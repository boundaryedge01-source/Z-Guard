<?php

use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Audit\AuditLogException;
use App\Domain\Audit\AuditVerification;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Owner;
use App\Models\OwnerAuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function verifyChain(): AuditVerification
{
    return app(AuditChainVerifier::class)->verify();
}

it('records employee changes by field name only, never the values', function () {
    $admin = makePanelUser(User::ROLE_ADMIN_HR);
    $this->actingAs($admin);

    $employee = Employee::factory()->create(['nik' => '3171011708950001', 'phone' => '081234567890']);
    $employee->update(['nik' => '3171011708950002', 'address' => 'Jl. Rahasia No. 1']);

    $log = AuditLog::query()->where('event', 'employee.updated')->latest('id')->firstOrFail();
    expect($log->context['fields'])->toBe(['address', 'nik'])
        ->and($log->actor_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe((string) $employee->id);

    $everything = json_encode(DB::table('audit_logs')->get());
    expect($everything)->not->toContain('3171011708950002')
        ->not->toContain('081234567890')
        ->not->toContain('Rahasia');

    expect(verifyChain()->valid)->toBeTrue();
});

it('records approval decisions and overrides', function () {
    $this->travelTo('2026-12-10 08:00:00');
    $org = makeRequestOrg();

    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/overtime-requests', [
        'work_date' => '2026-12-09',
        'start_time' => '17:30',
        'end_time' => '19:30',
        'reason' => 'Laporan bulanan',
    ])->assertCreated()->json('data.id');

    $this->actingAs($org->supervisor, 'sanctum')->postJson("/api/v1/approvals/overtime/{$id}/approve")->assertOk();

    expect(AuditLog::query()->where('event', 'request.submitted')->exists())->toBeTrue();
    $approved = AuditLog::query()->where('event', 'request.approved')->firstOrFail();
    expect($approved->context)->toMatchArray(['type' => 'overtime', 'step' => 1, 'override' => false])
        ->and($approved->actor_id)->toBe($org->supervisor->id)
        ->and(json_encode($approved->context))->not->toContain('Laporan bulanan');
});

it('records excel exports with the row count', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    Employee::factory()->count(3)->create();

    Livewire::test(ListEmployees::class)->callAction(TestAction::make('export')->arguments([]));

    $log = AuditLog::query()->where('event', 'export.excel')->firstOrFail();
    expect($log->context['report'])->toBe('pegawai')
        ->and($log->context['rows'])->toBe(3);
});

it('records panel and app logins without storing the identifier', function () {
    makeEmployeeUser();
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $admin->forceFill(['email' => 'hr@zeta.test', 'password' => 'Rahasia123'])->save();

    Auth::guard('web')->attempt(['email' => 'hr@zeta.test', 'password' => 'salah']);
    Auth::guard('web')->attempt(['email' => 'hr@zeta.test', 'password' => 'Rahasia123']);
    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'salah'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->assertOk();

    expect(AuditLog::query()->pluck('event')->all())
        ->toContain('auth.login_failed', 'auth.login', 'api.login_failed', 'api.login');

    $failed = AuditLog::query()->where('event', 'api.login_failed')->firstOrFail();
    expect($failed->context['identifier_hash'])->toHaveLength(64)
        ->and($failed->ip_hash)->toHaveLength(64)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('A0225')->not->toContain('hr@zeta.test')->not->toContain('127.0.0.1');
});

it('detects an edited, a removed, and a truncated audit record', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    Employee::factory()->count(4)->create();
    expect(verifyChain()->valid)->toBeTrue();

    $rows = DB::table('audit_logs')->orderBy('id')->pluck('id');

    // Ubah isi satu baris langsung di database.
    $original = DB::table('audit_logs')->where('id', $rows[2])->value('event');
    DB::table('audit_logs')->where('id', $rows[2])->update(['event' => 'employee.viewed']);
    expect(verifyChain())->valid->toBeFalse()->brokenId->toBe($rows[2]);
    DB::table('audit_logs')->where('id', $rows[2])->update(['event' => $original]);
    expect(verifyChain()->valid)->toBeTrue();

    // Hapus baris terakhir yang sudah pernah diverifikasi (jangkar di database pusat).
    DB::table('audit_logs')->where('id', $rows->last())->delete();
    expect(verifyChain())->valid->toBeFalse()->problem->toContain('hilang');

    // Hapus baris di tengah.
    DB::table('audit_logs')->where('id', $rows[1])->delete();
    expect(verifyChain())->valid->toBeFalse()->brokenId->toBe($rows[2]);
});

it('refuses to edit or delete audit records through the application', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    $log = AuditLog::query()->firstOrFail();

    expect(fn () => $log->update(['event' => 'x']))->toThrow(AuditLogException::class)
        ->and(fn () => $log->delete())->toThrow(AuditLogException::class);
});

it('shows the audit log only to superadmin and verifies the chain from the console', function () {
    makePanelUser(User::ROLE_SUPERVISOR);

    $this->actingAs(makePanelUser(User::ROLE_SUPERADMIN))->get('/admin/audit-logs')->assertOk()->assertSee('Log Audit');
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR))->get('/admin/audit-logs')->assertForbidden();

    $this->useCentralContext();
    $this->artisan('zguard:audit-verify')->expectsOutputToContain('utuh')->assertSuccessful();

    $this->tenant->run(fn () => DB::table('audit_logs')->where('id', DB::table('audit_logs')->min('id'))->update(['context' => '{"x":1}']));
    $this->artisan('zguard:audit-verify')->assertFailed();
});

it('keeps a separate chain for the owner panel', function () {
    $this->useCentralContext();
    Filament::setCurrentPanel('owner');
    $owner = Owner::factory()->create();

    $this->actingAs($owner, 'owner');
    $owner->update(['name' => 'Pemilik Baru']);

    expect(OwnerAuditLog::query()->pluck('event')->all())->toContain('owner.created', 'owner.updated')
        ->and(verifyChain()->valid)->toBeTrue();

    $this->get('http://localhost/owner/audit-logs')->assertOk();
});
