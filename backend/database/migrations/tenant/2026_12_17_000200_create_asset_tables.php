<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengeluaran CAPEX/OPEX dan aset tetap (Fase 3D). Nominal rupiah terenkripsi AES-256-GCM (kolom text).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tax_group', 30)->nullable();
            $table->string('method', 15)->default('straight_line');
            $table->unsignedSmallInteger('useful_life_months');
            $table->foreignId('asset_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('accumulated_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenditure_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 5);
            // OPEX: akun beban; CAPEX: akun aset dari kategori aset.
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('asset_category_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('kind', 5);
            $table->text('amount');
            $table->timestamps();

            $table->unique(['department_id', 'year', 'kind']);
        });

        Schema::create('expenditures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 5)->index();
            $table->foreignId('expenditure_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vendor')->nullable();
            $table->text('items');
            $table->text('amount');
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            // Realisasi oleh Finance setelah disetujui.
            $table->date('realized_on')->nullable();
            $table->text('actual_amount')->nullable();
            $table->string('payment_method', 10)->nullable();
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('receipt_path')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('realized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('asset_category_id')->constrained()->restrictOnDelete();
            $table->string('serial_no')->nullable();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('holder_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('acquired_on')->nullable();
            $table->text('cost');
            $table->text('residual');
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('expenditure_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assigned_at');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('confirm_device')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'returned_at']);
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7)->index();
            $table->text('amount');
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['asset_id', 'period']);
        });

        Schema::create('asset_disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 10);
            $table->text('proceeds');
            $table->text('book_value');
            $table->text('note')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Syarat langkah approval berdasarkan nominal & jenis (hanya untuk pengajuan pengeluaran).
        Schema::table('approval_flow_steps', function (Blueprint $table) {
            $table->unsignedBigInteger('min_amount')->nullable();
            $table->unsignedBigInteger('max_amount')->nullable();
            $table->string('kind', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('approval_flow_steps', function (Blueprint $table) {
            $table->dropColumn(['min_amount', 'max_amount', 'kind']);
        });
        Schema::dropIfExists('asset_disposals');
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('expenditures');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('expenditure_categories');
        Schema::dropIfExists('asset_categories');
    }
};
