<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            if (! Schema::hasColumn('pengajuan', 'tanggal_mulai_magang')) {
                $table->date('tanggal_mulai_magang')->nullable()->after('tanggal_surat')
                    ->comment('Tanggal mulai magang yang diajukan pada formulir institusi');
            }
            if (! Schema::hasColumn('pengajuan', 'tanggal_selesai_magang')) {
                $table->date('tanggal_selesai_magang')->nullable()->after('tanggal_mulai_magang')
                    ->comment('Tanggal selesai magang yang diajukan pada formulir institusi');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            $kolom = array_values(array_filter([
                Schema::hasColumn('pengajuan', 'tanggal_mulai_magang') ? 'tanggal_mulai_magang' : null,
                Schema::hasColumn('pengajuan', 'tanggal_selesai_magang') ? 'tanggal_selesai_magang' : null,
            ]));

            if ($kolom !== []) {
                $table->dropColumn($kolom);
            }
        });
    }
};
