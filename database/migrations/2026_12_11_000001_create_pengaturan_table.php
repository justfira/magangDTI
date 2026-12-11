<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel `pengaturan` — Menyimpan konfigurasi sistem dinamis yang dikelola Superadmin,
 * termasuk kuota maksimal pendaftar dalam satu form permohonan institusi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pengaturan')) {
            return;
        }

        Schema::create('pengaturan', function (Blueprint $table) {
            $table->string('kunci', 80)->primary();
            $table->string('nilai', 255);
            $table->unsignedInteger('diperbarui_oleh')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('diperbarui_oleh')
                ->references('id_pengguna')
                ->on('pengguna')
                ->nullOnDelete();
        });

        DB::table('pengaturan')->insert([
            'kunci'           => 'kuota_maks_permohonan_institusi',
            'nilai'           => '20',
            'diperbarui_oleh' => null,
            'updated_at'      => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan');
    }
};
