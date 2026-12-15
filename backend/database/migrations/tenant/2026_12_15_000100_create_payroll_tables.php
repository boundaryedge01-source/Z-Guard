<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul penggajian (Fase 3A). Semua nominal rupiah disimpan terenkripsi AES-256-GCM (kolom text).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('type', 10);
            $table->string('method', 10)->default('fixed');
            $table->boolean('taxable')->default(true);
            $table->boolean('bpjs_base')->default(false);
            $table->boolean('overtime_base')->default(false);
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('position_salary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('position_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->cascadeOnDelete();
            $table->text('amount');
            $table->timestamps();

            $table->unique(['position_id', 'salary_component_id']);
        });

        Schema::create('employee_salary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->cascadeOnDelete();
            $table->text('amount');
            $table->timestamps();

            $table->unique(['employee_id', 'salary_component_id']);
        });

        Schema::create('employee_payroll_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('ptkp_status', 5)->default('TK/0');
            $table->boolean('bpjs_kesehatan')->default(true);
            $table->boolean('bpjs_ketenagakerjaan')->default(true);
            $table->boolean('bpjs_jp')->default(true);
            $table->boolean('payroll_active')->default(true);
            $table->timestamps();
        });

        // Tarif BPJS, biaya jabatan, PTKP, dan lapisan Pasal 17 yang berlaku mulai tanggal tertentu.
        Schema::create('payroll_rate_sets', function (Blueprint $table) {
            $table->id();
            $table->date('effective_from')->unique();
            $table->json('rates');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // Tabel tarif efektif rata-rata PPh 21 bulanan (PP 58/2023); max_income kosong = lapisan teratas.
        Schema::create('ter_rates', function (Blueprint $table) {
            $table->id();
            $table->char('category', 1);
            $table->unsignedBigInteger('max_income')->nullable();
            $table->decimal('rate', 5, 2);
            $table->timestamps();

            $table->index(['category', 'max_income']);
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 15)->default('draft')->index();
            $table->unsignedInteger('employee_count')->default(0);
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        // Pengajuan persetujuan hasil hitung gaji; satu periode bisa diajukan ulang setelah ditolak.
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->text('reason')->nullable();
            $table->text('totals')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->text('gross');
            $table->text('deductions');
            $table->text('net');
            $table->text('tax_bruto');
            $table->text('pph21');
            $table->text('bpjs_employee');
            $table->text('bpjs_company');
            $table->text('snapshot')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
            $table->index(['employee_id', 'payroll_period_id']);
        });

        Schema::create('payslip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('type', 10);
            $table->string('quantity_label')->nullable();
            $table->text('amount');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Koreksi manual per pegawai per periode; tetap berlaku saat gaji dihitung ulang.
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->cascadeOnDelete();
            $table->text('amount');
            $table->text('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->text('amount');
            $table->unsignedTinyInteger('tenor_months');
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->char('period', 7)->index();
            $table->text('amount');
            $table->foreignId('payslip_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Pengajuan payroll tidak berasal dari pegawai, jadi langkah approval boleh tanpa pegawai.
        Schema::table('approval_steps', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payslip_items');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('ter_rates');
        Schema::dropIfExists('payroll_rate_sets');
        Schema::dropIfExists('employee_payroll_profiles');
        Schema::dropIfExists('employee_salary_items');
        Schema::dropIfExists('position_salary_items');
        Schema::dropIfExists('salary_components');
    }
};
