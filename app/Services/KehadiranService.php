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
    public const KEPERLUAN_PULANG = ['Kuliah', 'Kegiatan kampus', 'Keperluan lain'];

    public function jamPulang(): string
    {
        $jam = (string) config('presensi.jam_pulang', '16:00');

        return preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $jam) ? $jam : '16:00';
    }

    public function pulangLebihAwal(): bool
    {
        return now()->format('H:i') < $this->jamPulang();
    }

    public function dataAlasanPulang(\Illuminate\Http\Request $request): array
    {
        $data = ['jam_pulang_normal' => $this->jamPulang(), 'keperluan_pulang' => null, 'keterangan_pulang' => null];
        if (! $this->pulangLebihAwal()) {
            return $data;
        }

        return array_merge($data, $request->validate([
            'keperluan_pulang' => ['required', \Illuminate\Validation\Rule::in(self::KEPERLUAN_PULANG)],
            'keterangan_pulang' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'keperluan_pulang.required' => 'Anda check-out sebelum jadwal pulang. Pilih keperluan pulang lebih awal.',
            'keperluan_pulang.in' => 'Pilih keperluan yang tersedia.',
            'keterangan_pulang.required' => 'Keterangan pulang lebih awal wajib diisi agar mentor mengetahui alasannya.',
            'keterangan_pulang.min' => 'Jelaskan keperluan pulang lebih awal minimal 10 karakter.',
            'keterangan_pulang.max' => 'Keterangan maksimal 1000 karakter.',
        ]));
    }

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
        if (! $peserta->id_seksi || ! $peserta->id_mentor) {
            return 'Penempatan seksi dan mentor Anda belum ditetapkan.';
        }

        return null;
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
                    ->whereNotNull('waktu_checkin')->whereNotNull('waktu_checkout')
                    ->where(fn ($w) => $w->whereNotNull('id_pengajuan_kehadiran')->orWhere('sumber', 'SUSULAN')),
                'presensi as belum_checkout' => fn ($q) => $rentang($q, 'tanggal')
                    ->whereNotNull('waktu_checkin')->whereNull('waktu_checkout'),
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

    public function informasiTanggalTerpakai(PesertaMagang $peserta): array
    {
        $informasi = [];
        foreach ($peserta->pengajuanKehadiran()->whereDate('tanggal_kegiatan', '>=', today())
            ->whereIn('status', [PengajuanKehadiran::DINAS_LUAR, 'Menunggu Verifikasi', 'Disetujui'])->get() as $pengajuan) {
            $jenis = $pengajuan->jenis === 'IZIN' ? 'izin' : 'dinas luar / presensi susulan';
            $informasi[$pengajuan->tanggal_kegiatan->toDateString()] = 'Anda sudah mengajukan '.$jenis.' untuk tanggal ini ('.$pengajuan->status.'). Pengajuan baru untuk tanggal yang sama tidak dapat dibuat.';
        }
        foreach ($peserta->presensi()->whereDate('tanggal', '>=', today())->get() as $presensi) {
            $informasi[$presensi->tanggal->toDateString()] ??= 'Presensi pada tanggal ini sudah tercatat. Pengajuan izin atau susulan tidak dapat dibuat lagi.';
        }

        return $informasi;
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
