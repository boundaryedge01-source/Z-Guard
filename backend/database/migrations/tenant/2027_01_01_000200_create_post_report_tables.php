<?php

use Database\Seeders\ApprovalFlowSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Laporan pos (informasi dan temuan, dengan perintah atasan dan tindak lanjut) serta permintaan barang
 * (baterai, senter, dll.) yang disetujui atasan lalu dikirim dan diterima.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_reports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('audience', 20);
            $table->string('title', 150);
            $table->text('body');
            $table->string('photo_path')->nullable();
            $table->foreignId('patrol_scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'status']);
            $table->index(['area_id', 'created_at']);
        });

        Schema::create('post_report_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->text('body');
            $table->string('photo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('supply_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_name', 100);
            $table->unsignedSmallInteger('quantity');
            $table->string('unit', 20)->nullable();
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->foreignId('shipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shipping_note', 255)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'created_at']);
        });

        // Tenant yang sudah berjalan mendapat alur approval permintaan barang (atasan langsung).
        if (Role::query()->exists()) {
            (new ApprovalFlowSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_requests');
        Schema::dropIfExists('post_report_replies');
        Schema::dropIfExists('post_reports');
    }
};
