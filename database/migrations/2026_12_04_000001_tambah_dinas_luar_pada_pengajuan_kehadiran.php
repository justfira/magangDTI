<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Presensi susulan dua tahap (UC-09 revisi):
 *  1. Peserta melapor DINAS LUAR dari lokasi kegiatan: foto bukti + lokasi GPS tempat dinas + waktu lapor
 *     → status 'Dinas Luar' (foto disimpan di path_lampiran).
 *  2. Setelah kembali ke kantor DTI pada hari yang sama, peserta mengajukan presensi susulan
 *     → lokasi kantor disimpan di latitude/longitude/akurasi_meter, status 'Menunggu Verifikasi'.
 * Tidak menambah tabel: cukup kolom baru pada pengajuan_kehadiran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_kehadiran', function (Blueprint $table) {
            $table->decimal('lat_dinas', 10, 7)->nullable()->after('akurasi_meter')->comment('lokasi saat lapor dinas luar');
            $table->decimal('long_dinas', 10, 7)->nullable()->after('lat_dinas');
            $table->decimal('akurasi_dinas', 8, 2)->nullable()->after('long_dinas');
            $table->timestamp('waktu_lapor_dinas')->nullable()->after('akurasi_dinas')->comment('waktu server saat lapor dinas luar');
        });

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            return;
        }
        DB::statement('ALTER TABLE `pengajuan_kehadiran` DROP CONSTRAINT `chk_kehadiran_status`');
        DB::statement('ALTER TABLE `pengajuan_kehadiran` DROP CONSTRAINT `chk_kehadiran_susulan_lokasi`');
        DB::statement(<<<'SQL'
ALTER TABLE `pengajuan_kehadiran`
  ADD CONSTRAINT `chk_kehadiran_status` CHECK (`status` IN ('Dinas Luar','Menunggu Verifikasi','Disetujui','Ditolak')),
  ADD CONSTRAINT `chk_kehadiran_susulan_lokasi` CHECK (`jenis` <> 'SUSULAN' OR `status` = 'Dinas Luar'
      OR (`latitude` IS NOT NULL AND `longitude` IS NOT NULL AND `akurasi_meter` IS NOT NULL)),
  ADD CONSTRAINT `chk_kehadiran_dinas_luar` CHECK (`status` <> 'Dinas Luar' OR (`jenis` = 'SUSULAN'
      AND `lat_dinas` IS NOT NULL AND `long_dinas` IS NOT NULL AND `akurasi_dinas` IS NOT NULL
      AND `waktu_lapor_dinas` IS NOT NULL AND `path_lampiran` IS NOT NULL))
SQL);
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            // Laporan yang belum diajukan sebagai susulan tidak punya lokasi kantor, jadi dihapus agar aturan lama bisa dipasang lagi.
            DB::table('pengajuan_kehadiran')->where('status', 'Dinas Luar')->delete();
            DB::statement('ALTER TABLE `pengajuan_kehadiran` DROP CONSTRAINT `chk_kehadiran_dinas_luar`');
            DB::statement('ALTER TABLE `pengajuan_kehadiran` DROP CONSTRAINT `chk_kehadiran_susulan_lokasi`');
            DB::statement('ALTER TABLE `pengajuan_kehadiran` DROP CONSTRAINT `chk_kehadiran_status`');
            DB::statement(<<<'SQL'
ALTER TABLE `pengajuan_kehadiran`
  ADD CONSTRAINT `chk_kehadiran_status` CHECK (`status` IN ('Menunggu Verifikasi','Disetujui','Ditolak')),
  ADD CONSTRAINT `chk_kehadiran_susulan_lokasi` CHECK (`jenis` <> 'SUSULAN' OR (`latitude` IS NOT NULL AND `longitude` IS NOT NULL AND `akurasi_meter` IS NOT NULL))
SQL);
        }

        Schema::table('pengajuan_kehadiran', function (Blueprint $table) {
            $table->dropColumn(['lat_dinas', 'long_dinas', 'akurasi_dinas', 'waktu_lapor_dinas']);
        });
    }
};
