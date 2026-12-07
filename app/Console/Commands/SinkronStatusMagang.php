<?php

namespace App\Console\Commands;

use App\Models\PesertaMagang;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Sinkronkan kolom status_magang di database berdasarkan tanggal periode (WIB).
 * - Belum Mulai -> Aktif  : jika sudah ditempatkan dan tanggal_mulai <= hari ini <= tanggal_selesai
 * - Belum Mulai/Aktif -> Selesai : jika hari ini > tanggal_selesai
 */
class SinkronStatusMagang extends Command
{
    protected $signature = 'magang:sinkron-status';

    protected $description = 'Perbarui status_magang peserta otomatis berdasarkan tanggal mulai dan selesai (WIB).';

    public function handle(): int
    {
        $hariIniWib = Carbon::today(PesertaMagang::ZONA_WAKTU)->toDateString();

        $diaktifkan = PesertaMagang::where('status_magang', 'Belum Mulai')
            ->whereNotNull('id_seksi')
            ->whereNotNull('id_mentor')
            ->whereDate('tanggal_mulai', '<=', $hariIniWib)
            ->whereDate('tanggal_selesai', '>=', $hariIniWib)
            ->update(['status_magang' => 'Aktif']);

        $diselesaikan = PesertaMagang::whereIn('status_magang', ['Belum Mulai', 'Aktif'])
            ->whereDate('tanggal_selesai', '<', $hariIniWib)
            ->update(['status_magang' => 'Selesai']);

        $this->info("Sinkronisasi selesai ({$hariIniWib} WIB): {$diaktifkan} diaktifkan, {$diselesaikan} diselesaikan.");

        return self::SUCCESS;
    }
}
