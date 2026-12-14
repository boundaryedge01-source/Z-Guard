<?php

use App\Support\Crypto\BlindIndex;
use App\Support\Crypto\ColumnEncryptor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data sensitif pegawai, lokasi absensi, dan alasan pengajuan dienkripsi AES-256-GCM (kunci per perusahaan).
 * Kolom yang perlu dicari/dicek unik mendapat blind index HMAC-SHA256 "<kolom>_hash".
 * Data lama dienkripsi di sini; aman dijalankan ulang.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const EMPLOYEE_BLIND_INDEXES = [
        'nik' => BlindIndex::DIGITS,
        'npwp' => BlindIndex::DIGITS,
        'phone' => BlindIndex::PHONE,
        'bank_account_no' => BlindIndex::DIGITS,
    ];

    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->text('nik')->nullable()->after('name');
            $table->char('nik_hash', 64)->nullable()->unique()->after('nik');
            $table->text('npwp')->nullable()->after('nik_hash');
            $table->char('npwp_hash', 64)->nullable()->index()->after('npwp');
            $table->text('bpjs_kesehatan_no')->nullable()->after('npwp_hash');
            $table->text('bpjs_ketenagakerjaan_no')->nullable()->after('bpjs_kesehatan_no');
            $table->char('phone_hash', 64)->nullable()->index()->after('phone');
            $table->text('emergency_contact_name')->nullable()->after('address');
            $table->text('emergency_contact_relation')->nullable()->after('emergency_contact_name');
            $table->text('emergency_contact_phone')->nullable()->after('emergency_contact_relation');
            $table->char('bank_account_no_hash', 64)->nullable()->index()->after('bank_account_no');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->text('birth_date')->nullable()->change();
            $table->text('phone')->nullable()->change();
            $table->text('address')->nullable()->change();
            $table->text('bank_account_no')->nullable()->change();
            $table->text('bank_account_name')->nullable()->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->text('fcm_token')->nullable()->change();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        Schema::table('attendances', function (Blueprint $table): void {
            foreach (['check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng'] as $column) {
                $table->text($column)->nullable()->change();
            }
            $table->text('device_info')->nullable()->change();
        });

        Schema::table('attendance_rejections', function (Blueprint $table): void {
            $table->text('latitude')->nullable()->change();
            $table->text('longitude')->nullable()->change();
            $table->text('device_info')->nullable()->change();
        });

        $encryptor = app(ColumnEncryptor::class);
        $encryptor->process('employees', [
            'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'birth_date', 'phone', 'address',
            'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
            'bank_account_no', 'bank_account_name',
        ], self::EMPLOYEE_BLIND_INDEXES);
        $encryptor->process('users', ['fcm_token']);
        $encryptor->process('attendances', ['check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng', 'device_info']);
        $encryptor->process('attendance_rejections', ['latitude', 'longitude', 'device_info']);
        foreach (['leave_requests', 'overtime_requests', 'resignations', 'attendance_corrections'] as $table) {
            $encryptor->process($table, ['reason']);
        }
    }

    public function down(): void
    {
        // Sengaja tidak didekripsi kembali: data sensitif tidak boleh kembali tersimpan terbuka.
    }
};
