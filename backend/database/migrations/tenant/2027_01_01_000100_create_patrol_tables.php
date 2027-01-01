<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Patroli: titik QR per area, jumlah ronde per shift di area, ronde yang dijadwalkan saat absen masuk,
 * dan hasil pindai tiap titik (foto, waktu, GPS, catatan, kejanggalan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patrol_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            // Isi QR: acak dan rahasia. Dibuat ulang bila QR hilang atau difoto orang.
            $table->string('code', 64)->unique();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['area_id', 'is_active']);
        });

        Schema::table('area_shift', function (Blueprint $table) {
            // 0 = shift ini tanpa patroli. Jendela ronde = lama shift dibagi jumlah ronde.
            $table->unsignedTinyInteger('patrol_rounds')->default(0);
        });

        Schema::create('patrol_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->unsignedTinyInteger('round_no');
            $table->unsignedTinyInteger('rounds_total');
            $table->dateTime('window_start');
            $table->dateTime('window_end');
            $table->unsignedSmallInteger('checkpoints_total')->default(0);
            $table->unsignedSmallInteger('scans_count')->default(0);
            $table->string('status', 20)->default('menunggu');
            $table->timestamps();

            $table->unique(['attendance_id', 'round_no']);
            $table->index(['work_date', 'status']);
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('patrol_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patrol_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patrol_checkpoint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->dateTime('scanned_at');
            $table->string('photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_anomaly')->default(false);
            $table->string('device_info')->nullable();
            $table->timestamps();

            $table->unique(['patrol_round_id', 'patrol_checkpoint_id']);
            $table->index(['is_anomaly', 'scanned_at']);
        });

        // Tenant yang sudah berjalan mendapat permission patroli & laporan pos.
        if (Role::query()->exists()) {
            (new RoleSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patrol_scans');
        Schema::dropIfExists('patrol_rounds');
        Schema::table('area_shift', fn (Blueprint $table) => $table->dropColumn('patrol_rounds'));
        Schema::dropIfExists('patrol_checkpoints');
    }
};
