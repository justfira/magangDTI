<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kuota peserta per program magang.
 * Nullable agar program lama tetap valid (kosong = belum dibatasi); form program mewajibkannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('program_magang', 'kuota')) {
            return;
        }

        Schema::table('program_magang', function (Blueprint $table) {
            $table->unsignedSmallInteger('kuota')->nullable()->after('tanggal_selesai_magang')
                ->comment('Jumlah maksimal peserta diterima; null = belum dibatasi');
        });
    }

    public function down(): void
    {
        Schema::table('program_magang', function (Blueprint $table) {
            $table->dropColumn('kuota');
        });
    }
};
