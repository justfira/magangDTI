<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Periode pelaksanaan magang per program (berbeda dari periode pendaftaran tanggal_buka/tanggal_tutup).
 * Nullable agar program lama tetap valid; form program mewajibkannya untuk program baru/yang diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_magang', function (Blueprint $table) {
            if (! Schema::hasColumn('program_magang', 'tanggal_mulai_magang')) {
                $table->date('tanggal_mulai_magang')->nullable()->after('tanggal_tutup')
                    ->comment('Tanggal mulai pelaksanaan magang');
            }
            if (! Schema::hasColumn('program_magang', 'tanggal_selesai_magang')) {
                $table->date('tanggal_selesai_magang')->nullable()->after('tanggal_mulai_magang')
                    ->comment('Tanggal selesai pelaksanaan magang');
            }
        });
    }

    public function down(): void
    {
        Schema::table('program_magang', function (Blueprint $table) {
            $table->dropColumn(['tanggal_mulai_magang', 'tanggal_selesai_magang']);
        });
    }
};
