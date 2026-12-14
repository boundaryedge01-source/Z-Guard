<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log audit perusahaan: hanya ditambah, setiap baris terkunci ke baris sebelumnya lewat rantai HMAC-SHA256.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('occurred_at', 6)->index();
            $table->string('event', 64)->index();
            $table->string('channel', 16);
            $table->string('actor_type', 32)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->text('context')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();

            $table->index(['actor_type', 'actor_id']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
