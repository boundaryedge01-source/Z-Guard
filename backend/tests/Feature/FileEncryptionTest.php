<?php

use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Support\Crypto\EncryptedFiles;
use App\Support\Crypto\FileEncryptor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
});

function rawFile(string $path): string
{
    return (string) Storage::disk('local')->get($path);
}

it('stores the attendance selfie encrypted and serves the original image', function () {
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id]), ['Accept' => 'application/json'])
        ->assertCreated();
    $attendance = Attendance::firstOrFail();

    $raw = rawFile($attendance->check_in_photo);
    expect($raw)->toStartWith(EncryptedFiles::HEADER)
        ->and(str_contains($raw, "\xFF\xD8\xFF"))->toBeFalse()
        ->and(str_contains($raw, 'JFIF'))->toBeFalse();

    $response = $this->actingAs($user, 'sanctum')->get("/api/v1/attendances/{$attendance->id}/photo/in")->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->getContent())->toStartWith("\xFF\xD8\xFF");
});

it('stores the profile photo encrypted', function () {
    $user = makeEmployeeUser();

    $this->actingAs($user, 'sanctum')->post('/api/v1/me/photo', [
        'photo' => UploadedFile::fake()->image('saya.png', 200, 200),
    ], ['Accept' => 'application/json'])->assertOk();

    $path = $user->employee->fresh()->photo_path;
    expect(rawFile($path))->toStartWith(EncryptedFiles::HEADER)
        ->and(str_contains(rawFile($path), "\x89PNG"))->toBeFalse();

    $response = $this->actingAs($user, 'sanctum')->get('/api/v1/me/photo')->assertOk();
    expect($response->getContent())->toStartWith("\x89PNG");
});

it('stores request attachments encrypted', function () {
    $org = makeRequestOrg();
    $pdf = "%PDF-1.4\n% surat dokter rahasia\n";

    $id = $this->actingAs($org->employee, 'sanctum')->post('/api/v1/leave-requests', [
        'leave_type_id' => leaveTypeId('SAKIT'),
        'start_date' => now()->toDateString(),
        'end_date' => now()->toDateString(),
        'reason' => 'Demam',
        'attachment' => UploadedFile::fake()->createWithContent('surat.pdf', $pdf),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    $path = $org->employee->employee->leaveRequests()->findOrFail($id)->attachment_path;
    expect(rawFile($path))->not->toContain('surat dokter rahasia');

    $response = $this->actingAs($org->supervisor, 'sanctum')->get("/api/v1/requests/leave/{$id}/attachment")->assertOk();
    expect($response->getContent())->toBe($pdf);
});

it('serves files to the admin panel only through a short-lived link bound to the account', function () {
    $files = app(EncryptedFiles::class);
    $jpeg = UploadedFile::fake()->image('a.jpg')->getContent();
    $files->put('attendance/2026/12/in-test.jpg', $jpeg);

    $hr = makePanelUser(User::ROLE_ADMIN_HR);
    $other = makePanelUser(User::ROLE_SUPERVISOR);

    $this->actingAs($hr);
    $url = $files->temporaryUrl('attendance/2026/12/in-test.jpg');

    expect($this->get($url)->assertOk()->getContent())->toBe($jpeg);
    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($hr)->get(route('secure-files.show', ['path' => 'attendance/2026/12/in-test.jpg', 'u' => $hr->id]))->assertForbidden();

    $this->travel(EncryptedFiles::URL_TTL_MINUTES + 1)->minutes();
    $this->actingAs($hr)->get($url)->assertForbidden();
});

it('encrypts files uploaded from the admin panel', function () {
    $this->actingAs(makePanelUser(User::ROLE_SUPERADMIN));
    $employee = Employee::factory()->create();

    Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
        ->set('data.photo_path', UploadedFile::fake()->image('foto.jpg'))
        ->call('save')
        ->assertHasNoFormErrors();

    $path = $employee->fresh()->photo_path;
    expect($path)->toStartWith('employees/photos/')
        ->and(rawFile($path))->toStartWith(EncryptedFiles::HEADER)
        ->and(app(EncryptedFiles::class)->get($path))->toStartWith("\xFF\xD8\xFF");
});

it('encrypts existing plaintext files once and re-encrypts them after key rotation', function () {
    $jpeg = UploadedFile::fake()->image('lama.jpg')->getContent();
    Storage::disk('local')->put('attendance/2025/01/in-lama.jpg', $jpeg);
    Storage::disk('local')->put('requests/leave/2025/01/surat.pdf', '%PDF-1.4 lama');

    $encryptor = app(FileEncryptor::class);
    expect($encryptor->process())->toBe(2)
        ->and($encryptor->process())->toBe(0)
        ->and(rawFile('attendance/2025/01/in-lama.jpg'))->toStartWith(EncryptedFiles::HEADER);

    $before = rawFile('attendance/2025/01/in-lama.jpg');
    config([
        'zguard.crypto.previous_keys' => [config('zguard.crypto.key')],
        'zguard.crypto.key' => 'base64:'.base64_encode(random_bytes(32)),
    ]);

    expect(app(EncryptedFiles::class)->get('attendance/2025/01/in-lama.jpg'))->toBe($jpeg)
        ->and($encryptor->process())->toBe(2)
        ->and(rawFile('attendance/2025/01/in-lama.jpg'))->not->toBe($before);

    config(['zguard.crypto.previous_keys' => []]);
    expect(app(EncryptedFiles::class)->get('attendance/2025/01/in-lama.jpg'))->toBe($jpeg);
});

it('rotates every tenant with the console command', function () {
    $employee = Employee::factory()->create(['nik' => '3171011708950001']);
    $oldCiphertext = DB::table('employees')->where('id', $employee->id)->value('nik');
    $this->useCentralContext();

    config([
        'zguard.crypto.previous_keys' => [config('zguard.crypto.key')],
        'zguard.crypto.key' => 'base64:'.base64_encode(random_bytes(32)),
    ]);

    $this->artisan('zguard:crypto-rotate')->expectsOutputToContain('test')->assertSuccessful();

    config(['zguard.crypto.previous_keys' => []]);
    $this->tenant->run(function () use ($employee, $oldCiphertext): void {
        expect(DB::table('employees')->where('id', $employee->id)->value('nik'))->not->toBe($oldCiphertext)
            ->and(Employee::find($employee->id)->nik)->toBe('3171011708950001');
    });
});
