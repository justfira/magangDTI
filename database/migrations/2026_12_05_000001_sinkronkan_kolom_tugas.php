<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyusulkan perubahan skema tabel tugas (commit 14bc9c1) ke database yang sudah
 * terlanjur menjalankan 2026_11_03_000013_create_tugas_table versi lama.
 * Setiap kolom dicek dulu, jadi aman untuk database baru yang sudah punya kolomnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tugas', function (Blueprint $table) {
            $table->dateTime('tenggat')->change();
        });

        Schema::table('tugas', function (Blueprint $table) {
            if (! Schema::hasColumn('tugas', 'jumlah_progres')) {
                $table->unsignedTinyInteger('jumlah_progres')->default(1)->after('tenggat')
                    ->comment('Jumlah target progres yang ditentukan mentor saat membuat tugas');
            }
            if (! Schema::hasColumn('tugas', 'judul_progres')) {
                $table->json('judul_progres')->nullable()->after('jumlah_progres')
                    ->comment('Daftar judul untuk tiap tahapan progres dalam format JSON');
            }
            if (! Schema::hasColumn('tugas', 'nilai')) {
                $table->unsignedSmallInteger('nilai')->nullable()->after('status')
                    ->comment('Nilai akhir tugas (0-100)');
            }
            if (! Schema::hasColumn('tugas', 'catatan_nilai')) {
                $table->text('catatan_nilai')->nullable()->after('nilai')
                    ->comment('Catatan atau umpan balik penilaian akhir');
            }
            if (! Schema::hasColumn('tugas', 'path_dokumen')) {
                $table->string('path_dokumen', 255)->nullable()->after('catatan_nilai')
                    ->comment('Path berkas lampiran instruksi dari mentor');
            }
        });
    }

    public function down(): void
    {
        // Sengaja kosong: kolom-kolom ini bagian dari skema resmi create_tugas_table.
    }
};
