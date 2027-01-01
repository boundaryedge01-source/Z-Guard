<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table): void {
            // ID akun Google ("sub"): tetap walau alamat Gmail diganti. Email hanya untuk ditampilkan (terenkripsi).
            $table->string('google_sub', 64)->nullable()->unique();
            $table->text('google_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('owners', function (Blueprint $table): void {
            $table->dropUnique(['google_sub']);
            $table->dropColumn(['google_sub', 'google_email']);
        });
    }
};
