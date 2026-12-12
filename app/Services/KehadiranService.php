<?php

namespace App\Services;

use App\Models\PengajuanKehadiran;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class KehadiranService
{
    public function __construct(private GeofenceService $geofence)
    {
    }

    public function alasanTidakBoleh(?PesertaMagang $peserta, CarbonInterface $tanggal): ?string
    {
        if (! $peserta) {
            return 'Anda belum terdaftar sebagai peserta magang.';
        }
        if ($peserta->status_magang !== 'Aktif') {
            return 'Status magang Anda bukan Aktif, presensi tidak dapat dilakukan.';
        }
        if ($tanggal->lt($peserta->tanggal_mulai) || $tanggal->gt($peserta->tanggal_selesai)) {
            return 'Tanggal tersebut berada di luar periode magang Anda.';
        }
        if (! $this->hariKerja($tanggal)) {
            return $tanggal->isToday() ? 'Hari ini bukan hari kerja, presensi tidak dibuka.' : 'Tanggal tersebut bukan hari kerja.';
        }
        if (! $peserta->id_seksi || ! $peserta->id_mentor) {
            return 'Penempatan seksi dan mentor Anda belum ditetapkan.';
        }

        return null;
    }

    public function hariKerja(CarbonInterface $tanggal): bool
    {
        return in_array($tanggal->dayOfWeekIso, (array) config('presensi.hari_kerja'), true);
    }

    public function diLuarJamPresensi(): ?string
    {
        $mulai = (string) config('presensi.jam_mulai');
        $selesai = (string) config('presensi.jam_selesai');
        $sekarang = now()->format('H:i');

        return ($sekarang < $mulai || $sekarang > $selesai)
            ? "Presensi hanya dapat dilakukan pukul {$mulai}–{$selesai} (waktu server)."
            : null;
    }

    public function periksaLokasi(array $input): array
    {
        $lat = $input['latitude'] ?? null;
        $lon = $input['longitude'] ?? null;
        $akurasi = $input['akurasi'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lon) || ! is_numeric($akurasi)) {
            return [null, 'Lokasi diperlukan untuk melakukan presensi. Izinkan akses lokasi di browser Anda.'];
        }
        if (abs((float) $lat) > 90 || abs((float) $lon) > 180 || (float) $akurasi < 0) {
            return [null, 'Data lokasi tidak valid.'];
        }

        $hasil = $this->geofence->periksa((float) $lat, (float) $lon, (float) $akurasi);
        if (! $hasil['valid']) {
            return [null, $hasil['pesan'].' (jarak ± '.round($hasil['jarak']).' m)'];
        }

        return [['latitude' => (float) $lat, 'longitude' => (float) $lon, 'akurasi' => (float) $akurasi], null];
    }

    public function rekapBulanan(int $tahun, int $bulan): Collection
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth();
        $rentang = fn ($q, string $kolom) => $q->whereBetween($kolom, [$awal->toDateString(), $akhir->toDateString()]);

        return PesertaMagang::query()
            ->with(['pengguna', 'seksi'])
            ->whereDate('tanggal_mulai', '<=', $akhir)
            ->whereDate('tanggal_selesai', '>=', $awal)
            ->withCount([
                'presensi as hadir' => fn ($q) => Presensi::syaratHadir($rentang($q, 'tanggal')),
                'presensi as hadir_susulan' => fn ($q) => $rentang($q, 'tanggal')
                    ->where(fn ($w) => $w->whereNotNull('id_pengajuan_kehadiran')->orWhere('sumber', 'SUSULAN')),
                'presensi as belum_checkout' => fn ($q) => $rentang($q, 'tanggal')
                    ->whereNull('id_pengajuan_kehadiran')->where('sumber', '<>', 'SUSULAN')->whereNull('waktu_checkout'),
                'pengajuanKehadiran as izin' => fn ($q) => $rentang($q, 'tanggal_kegiatan')
                    ->where('jenis', 'IZIN')->where('status', 'Disetujui'),
            ])
            ->get()
            ->sortBy(fn ($p) => $p->pengguna->nama_lengkap)
            ->values();
    }

    public function adaPengajuanAktif(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->pengajuanKehadiran()
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->whereIn('status', [PengajuanKehadiran::DINAS_LUAR, 'Menunggu Verifikasi', 'Disetujui'])
            ->exists();
    }

    public function susulanBerjalan(PesertaMagang $peserta, CarbonInterface $tanggal): ?PengajuanKehadiran
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'SUSULAN')->whereIn('status', [PengajuanKehadiran::DINAS_LUAR, 'Menunggu Verifikasi'])
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->first();
    }

    public function laporanDinasLuar(PesertaMagang $peserta, CarbonInterface $tanggal): ?PengajuanKehadiran
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'SUSULAN')->where('status', PengajuanKehadiran::DINAS_LUAR)
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->first();
    }

    public function periksaLokasiDinas(array $input): array
    {
        $lat = $input['latitude'] ?? null;
        $lon = $input['longitude'] ?? null;
        $akurasi = $input['akurasi'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lon) || ! is_numeric($akurasi)) {
            return [null, 'Lokasi diperlukan untuk melapor dinas luar. Izinkan akses lokasi di browser Anda.'];
        }
        if (abs((float) $lat) > 90 || abs((float) $lon) > 180 || (float) $akurasi < 0) {
            return [null, 'Data lokasi tidak valid.'];
        }
        if ((float) $akurasi > (float) config('presensi.dinas_luar.batas_akurasi_meter')) {
            return [null, 'Akurasi lokasi terlalu rendah, coba lagi di area terbuka.'];
        }
        $terdekat = $this->geofence->terdekat((float) $lat, (float) $lon);
        if ($terdekat['di_dalam']) {
            return [null, 'Anda sedang berada di lokasi presensi ('.$terdekat['lokasi']['nama'].'). Lakukan check-in biasa di menu Presensi.'];
        }

        return [['latitude' => (float) $lat, 'longitude' => (float) $lon, 'akurasi' => (float) $akurasi, 'jarak' => $terdekat['jarak']], null];
    }

    public function izinPenuhDisetujui(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'IZIN')->where('status', 'Disetujui')
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->exists();
    }

    public function sudahTercatat(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->presensi()->whereDate('tanggal', $tanggal->toDateString())->exists();
    }
}
