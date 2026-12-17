<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembukuan (Fase 3C): bagan akun, periode buku, pusat biaya, jurnal, dan saldo.
 * Semua nominal rupiah dan keterangan jurnal disimpan terenkripsi AES-256-GCM (kolom text).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type', 10)->index();
            $table->string('normal_balance', 6);
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->boolean('is_postable')->default(true);
            // Akun yang dipakai posting otomatis, misalnya salary_payable. Tidak bisa dihapus.
            $table->string('system_key', 40)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 10)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('type', 12);
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['type', 'ref_id']);
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            // Nomor diberikan saat posting, berurutan per tahun tanpa celah (JU-2027-000001).
            $table->string('number', 20)->nullable()->unique();
            $table->date('date');
            $table->foreignId('fiscal_period_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 10)->default('draft')->index();
            $table->string('source_type', 30)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            // Kunci sumber yang masih aktif (mis. payroll_period:5); dikosongkan saat jurnal dibatalkan.
            $table->string('source_key', 60)->nullable()->unique();
            $table->text('description');
            $table->foreignId('reversal_of_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            // Kolom approval untuk jurnal manual (Finance lalu Direktur).
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->text('reason')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->nullable()->index();
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
            $table->index('date');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->text('debit');
            $table->text('credit');
            $table->text('memo')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['account_id', 'journal_id']);
        });

        // Ringkasan mutasi per akun × periode × pusat biaya; dibangun ulang tiap ada posting/pembatalan.
        Schema::create('account_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fiscal_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('debit');
            $table->text('credit');
            $table->timestamps();

            $table->index(['fiscal_period_id', 'account_id']);
        });

        Schema::create('opening_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->text('debit');
            $table->text('credit');
            $table->timestamps();

            $table->index(['year', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balances');
        Schema::dropIfExists('account_balances');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('accounts');
    }
};
