<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['presensi', 'pengajuan_kehadiran'] as $nama) {
            Schema::table($nama, function (Blueprint $table) {
                $table->string('jam_pulang_normal', 5)->nullable();
                $table->string('keperluan_pulang', 40)->nullable();
                $table->text('keterangan_pulang')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['presensi', 'pengajuan_kehadiran'] as $nama) {
            Schema::table($nama, function (Blueprint $table) {
                $table->dropColumn(['jam_pulang_normal', 'keperluan_pulang', 'keterangan_pulang']);
            });
        }
    }
};
