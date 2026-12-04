<?php

namespace App\Services;

use App\Models\PengajuanKehadiran;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Aturan bisnis kehadiran yang dipakai bersama oleh Modul D
 * (UC-08 presensi reguler, UC-09 presensi susulan, UC-10 rekap, UC-11 izin).
 */
class KehadiranService
{
    public function __construct(private GeofenceService $geofence)
    {
    }

    /**
     * Syarat dasar peserta boleh presensi / mengajukan kehadiran pada suatu tanggal.
     * Mengembalikan pesan penolakan, atau null jika boleh.
     */
    public function alasanTidakBoleh(?PesertaMagang $peserta, CarbonInterface $tanggal): ?string
    {
        if (! $peserta) {
            return 'Anda belum terdaftar sebagai peserta magang.';
        }
        if ($peserta->status_magang !== 'Aktif') {
            return 'Status magang Anda bukan Aktif, presensi tidak dapat dilakukan.';          // UC-08 E3
        }
        if ($tanggal->lt($peserta->tanggal_mulai) || $tanggal->gt($peserta->tanggal_selesai)) {
            return 'Tanggal tersebut berada di luar periode magang Anda.';                     // UC-11 E1
        }
        if (! $this->hariKerja($tanggal)) {
            return $tanggal->isToday() ? 'Hari ini bukan hari kerja, presensi tidak dibuka.' : 'Tanggal tersebut bukan hari kerja.';
        }
        if (! $peserta->id_seksi || ! $peserta->id_mentor) {
            return 'Penempatan seksi dan mentor Anda belum ditetapkan.';                       // prasyarat UC-08
        }

        return null;
    }

    public function hariKerja(CarbonInterface $tanggal): bool
    {
        return in_array($tanggal->dayOfWeekIso, (array) config('presensi.hari_kerja'), true);
    }

    /**
     * Check-in, lapor dinas luar, dan presensi susulan hanya pada jam presensi (waktu server).
     * Check-out tidak dibatasi agar peserta yang pulang larut tetap bisa menutup presensinya.
     */
    public function diLuarJamPresensi(): ?string
    {
        $mulai = (string) config('presensi.jam_mulai');
        $selesai = (string) config('presensi.jam_selesai');
        $sekarang = now()->format('H:i');

        return ($sekarang < $mulai || $sekarang > $selesai)
            ? "Presensi hanya dapat dilakukan pukul {$mulai}–{$selesai} (waktu server)."
            : null;
    }

    /**
     * Validasi lokasi dari browser (UC-08 langkah 4–7, UC-09 langkah 6–7).
     *
     * @return array{0: array{latitude: float, longitude: float, akurasi: float}|null, 1: string|null}
     *         [data lokasi, pesan penolakan]
     */
    public function periksaLokasi(array $input): array
    {
        $lat = $input['latitude'] ?? null;
        $lon = $input['longitude'] ?? null;
        $akurasi = $input['akurasi'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lon) || ! is_numeric($akurasi)) {
            return [null, 'Lokasi diperlukan untuk melakukan presensi. Izinkan akses lokasi di browser Anda.'];   // UC-08 E1
        }
        if (abs((float) $lat) > 90 || abs((float) $lon) > 180 || (float) $akurasi < 0) {
            return [null, 'Data lokasi tidak valid.'];
        }

        $hasil = $this->geofence->periksa((float) $lat, (float) $lon, (float) $akurasi);
        if (! $hasil['valid']) {
            return [null, $hasil['pesan'].' (jarak ± '.round($hasil['jarak']).' m)'];                          // UC-08 E2
        }

        return [['latitude' => (float) $lat, 'longitude' => (float) $lon, 'akurasi' => (float) $akurasi], null];
    }

    /**
     * Rekap kehadiran bulanan per peserta (UC-10 langkah 5–11).
     *  - hadir      : lihat Presensi::syaratHadir() — check-in & check-out lengkap (reguler/koreksi) atau dari susulan disetujui.
     *                 Satu tanggal = satu hari karena UNIQUE (id_peserta_magang, tanggal).
     *  - hadir_susulan : bagian dari hadir yang berasal dari presensi susulan (tetap terhitung walau jamnya dikoreksi).
     *  - izin       : izin disetujui, TIDAK dihitung sebagai hadir.
     *  - belum_checkout : check-in tanpa check-out (bukan susulan), tidak dihitung hadir (perlu dikoreksi).
     */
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

    /** Masih ada pengajuan izin/susulan (menunggu atau disetujui) pada tanggal tersebut. */
    public function adaPengajuanAktif(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->pengajuanKehadiran()
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->whereIn('status', [PengajuanKehadiran::DINAS_LUAR, 'Menunggu Verifikasi', 'Disetujui'])
            ->exists();
    }

    /**
     * Presensi susulan peserta pada tanggal tersebut yang masih berjalan: Dinas Luar (tahap 1) atau Menunggu Verifikasi (tahap 2).
     * Selama ada, check-in biasa ditutup agar tidak bentrok dengan susulan yang sedang diproses.
     */
    public function susulanBerjalan(PesertaMagang $peserta, CarbonInterface $tanggal): ?PengajuanKehadiran
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'SUSULAN')->whereIn('status', [PengajuanKehadiran::DINAS_LUAR, 'Menunggu Verifikasi'])
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->first();
    }

    /** Laporan dinas luar (tahap 1 presensi susulan) milik peserta pada tanggal tersebut, jika ada. */
    public function laporanDinasLuar(PesertaMagang $peserta, CarbonInterface $tanggal): ?PengajuanKehadiran
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'SUSULAN')->where('status', PengajuanKehadiran::DINAS_LUAR)
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->first();
    }

    /**
     * Lokasi saat melapor dinas luar: wajib ada dan cukup akurat, tetapi justru TIDAK boleh di kantor DTI
     * (kalau sudah di kantor, peserta cukup check-in biasa). Mengembalikan [lokasi|null, pesan galat|null].
     */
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
        $kantor = config('presensi.kantor');
        $jarak = $this->geofence->jarakMeter((float) $lat, (float) $lon, (float) $kantor['latitude'], (float) $kantor['longitude']);
        if ($jarak <= (float) $kantor['radius_meter']) {
            return [null, 'Anda sedang berada di kantor DTI. Lakukan check-in biasa di menu Presensi.'];
        }

        return [['latitude' => (float) $lat, 'longitude' => (float) $lon, 'akurasi' => (float) $akurasi, 'jarak' => $jarak], null];
    }

    /** Izin yang sudah disetujui mentor pada tanggal tersebut (UC-11: tidak boleh sekaligus hadir). */
    public function izinPenuhDisetujui(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->pengajuanKehadiran()
            ->where('jenis', 'IZIN')->where('status', 'Disetujui')
            ->whereDate('tanggal_kegiatan', $tanggal->toDateString())
            ->exists();
    }

    /** Sudah ada catatan presensi (reguler/susulan/koreksi) pada tanggal tersebut. */
    public function sudahTercatat(PesertaMagang $peserta, CarbonInterface $tanggal): bool
    {
        return $peserta->presensi()->whereDate('tanggal', $tanggal->toDateString())->exists();
    }
}
