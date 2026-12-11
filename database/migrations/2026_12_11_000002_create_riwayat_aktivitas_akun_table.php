<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('riwayat_aktivitas_akun')) {
            Schema::create('riwayat_aktivitas_akun', function (Blueprint $table) {
                $table->increments('id_riwayat');
                $table->unsignedInteger('id_peserta_magang')->nullable();
                $table->unsignedInteger('id_pengguna');
                $table->unsignedInteger('dilakukan_oleh')->nullable();
                $table->string('jenis_aktivitas', 50);
                $table->string('keterangan', 255);
                $table->timestamp('created_at')->nullable();

                $table->index(['id_peserta_magang', 'created_at']);
                $table->index(['id_pengguna', 'created_at']);

                $table->foreign('id_peserta_magang')
                    ->references('id_peserta_magang')
                    ->on('peserta_magang')
                    ->nullOnDelete();
                $table->foreign('id_pengguna')
                    ->references('id_pengguna')
                    ->on('pengguna')
                    ->cascadeOnDelete();
                $table->foreign('dilakukan_oleh')
                    ->references('id_pengguna')
                    ->on('pengguna')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_aktivitas_akun');
    }
};
