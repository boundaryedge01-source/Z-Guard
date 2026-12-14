<?php

use App\Exports\EmployeesExport;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Rules\UniqueBlindIndex;
use App\Support\Crypto\ColumnEncryptor;
use App\Support\Crypto\DataEncrypter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

function sensitiveEmployee(array $attributes = []): Employee
{
    return Employee::factory()->create([
        'nik' => '3171011708950001',
        'npwp' => '12.345.678.9-012.000',
        'phone' => '0812-3456-7890',
        'bank_account_no' => '1234567890',
        'birth_date' => '1995-08-17',
        ...$attributes,
    ]);
}

it('stores identity and bank data encrypted and reads it back', function () {
    $employee = sensitiveEmployee();
    $raw = DB::table('employees')->where('id', $employee->id)->first();

    foreach (['nik', 'npwp', 'phone', 'bank_account_no', 'birth_date'] as $column) {
        expect($raw->{$column})->not->toContain('3171011708950001')
            ->and($raw->{$column})->not->toContain('1234567890')
            ->and($raw->{$column})->not->toContain('1995-08-17');
    }

    $payload = json_decode(base64_decode($raw->nik), true);
    expect($payload)->toHaveKey('tag')
        ->and($payload['tag'])->not->toBeEmpty();

    $fresh = Employee::find($employee->id);
    expect($fresh->nik)->toBe('3171011708950001')
        ->and($fresh->phone)->toBe('0812-3456-7890')
        ->and($fresh->birth_date->toDateString())->toBe('1995-08-17');
});

it('encrypts attendance location and device info', function () {
    $attendance = Attendance::factory()->create([
        'check_in_lat' => -6.2915123,
        'check_in_lng' => 106.8106456,
        'device_info' => 'Samsung A15 / Android 14',
    ]);
    $raw = DB::table('attendances')->where('id', $attendance->id)->first();

    expect($raw->check_in_lat)->not->toContain('6.29')
        ->and($raw->device_info)->not->toContain('Samsung')
        ->and(Attendance::find($attendance->id)->check_in_lat)->toBe(-6.2915123);
});

it('uses a different key for every company', function () {
    $ciphertext = DB::table('employees')->where('id', sensitiveEmployee()->id)->value('nik');

    $otherCompany = $this->createTenantFromTemplate('beta');
    $otherCompany->run(function () use ($ciphertext): void {
        expect(fn () => app(DataEncrypter::class)->decryptString($ciphertext))->toThrow(DecryptException::class);
    });

    expect(app(DataEncrypter::class)->decryptString($ciphertext))->toBe('3171011708950001');
});

it('finds encrypted values through the HMAC blind index', function () {
    $employee = sensitiveEmployee();

    expect($employee->nik_hash)->toHaveLength(64)
        ->and(Employee::whereBlind('nik', '3171 0117 0895 0001')->value('id'))->toBe($employee->id)
        ->and(Employee::whereBlind('phone', '+62 812 3456 7890')->value('id'))->toBe($employee->id)
        ->and(Employee::whereBlind('npwp', '123456789012000')->value('id'))->toBe($employee->id)
        ->and(Employee::whereBlind('nik', '3171011708950002')->exists())->toBeFalse()
        ->and(Employee::whereBlind('nik', null)->exists())->toBeFalse();
});

it('rejects a NIK that another employee already uses', function () {
    $owner = sensitiveEmployee();

    $validate = fn (?int $ignore) => Validator::make(
        ['nik' => '3171011708950001'],
        ['nik' => [new UniqueBlindIndex(Employee::class, 'nik', $ignore)]],
    );

    expect($validate(null)->fails())->toBeTrue()
        ->and($validate($owner->id)->fails())->toBeFalse();
});

it('masks identity and bank data in exports for roles without the sensitive permission', function () {
    $employee = sensitiveEmployee()->load(['department', 'position', 'branch', 'area', 'supervisor']);
    $export = new EmployeesExport(Employee::query());
    $headings = $export->headings();

    $this->actingAs(makePanelUser(User::ROLE_SUPERVISOR));
    $row = array_combine($headings, $export->map($employee));
    expect($row['nik'])->toBe('••••••••••••0001')
        ->and($row['no_rekening'])->toBe('••••••7890')
        ->and($row['tanggal_lahir'])->toBeNull();

    $this->actingAs(makePanelUser(User::ROLE_ADMIN_PAYROLL));
    $row = array_combine($headings, $export->map($employee));
    expect($row['nik'])->toBe('3171011708950001')
        ->and($row['no_rekening'])->toBe('1234567890');
});

it('encrypts plaintext rows left from before encryption, once', function () {
    $employee = Employee::factory()->create();
    DB::table('employees')->where('id', $employee->id)->update(['nik' => '3171011708950009', 'phone' => '081211112222']);

    $encryptor = app(ColumnEncryptor::class);
    $blind = ['nik' => 'digits', 'phone' => 'phone'];

    expect($encryptor->process('employees', ['nik', 'phone'], $blind))->toBe(1)
        ->and($encryptor->process('employees', ['nik', 'phone'], $blind))->toBe(0);

    $fresh = Employee::find($employee->id);
    expect($fresh->nik)->toBe('3171011708950009')
        ->and(Employee::whereBlind('phone', '+6281211112222')->value('id'))->toBe($employee->id);
});

it('re-encrypts data with a new key during rotation', function () {
    $employee = sensitiveEmployee();
    $oldKey = config('zguard.crypto.key');
    $oldCiphertext = DB::table('employees')->where('id', $employee->id)->value('nik');

    config([
        'zguard.crypto.key' => 'base64:'.base64_encode(random_bytes(32)),
        'zguard.crypto.previous_keys' => [$oldKey],
    ]);

    expect(Employee::find($employee->id)->nik)->toBe('3171011708950001');

    app(ColumnEncryptor::class)->process('employees', ['nik', 'phone'], ['nik' => 'digits', 'phone' => 'phone']);

    $newCiphertext = DB::table('employees')->where('id', $employee->id)->value('nik');
    expect($newCiphertext)->not->toBe($oldCiphertext)
        ->and(app(DataEncrypter::class)->usesPreviousKey($newCiphertext))->toBeFalse()
        ->and(Employee::whereBlind('nik', '3171011708950001')->value('id'))->toBe($employee->id);

    config(['zguard.crypto.previous_keys' => []]);
    expect(Employee::find($employee->id)->nik)->toBe('3171011708950001');
});
