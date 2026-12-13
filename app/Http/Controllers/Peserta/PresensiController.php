<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKehadiran;
use App\Models\Presensi;
use App\Services\KehadiranService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class PresensiController extends Controller
{
    public function __construct(private KehadiranService $kehadiran)
    {
    }

    public function index(Request $request): View
    {
        $peserta = $this->pesertaLogin();
        abort_unless($peserta, 403, 'Anda belum terdaftar sebagai peserta magang.');

        $hariIni = $peserta->presensi()->whereDate('tanggal', today())->first();
        $riwayat = $peserta->presensi()
            ->whereYear('tanggal', today()->year)->whereMonth('tanggal', today()->month)
            ->orderByDesc('tanggal')->get();

        return view('peserta.presensi.index', [
            'peserta' => $peserta,
            'hariIni' => $hariIni,
            'riwayat' => $riwayat,
            'jamPulang' => $this->kehadiran->jamPulang(),
            'pulangAwal' => $this->kehadiran->pulangLebihAwal(),
            'alasanTidakBoleh' => $this->kehadiran->alasanTidakBoleh($peserta, today())
                ?? ($this->kehadiran->izinPenuhDisetujui($peserta, today()) ? 'Anda memiliki izin penuh yang disetujui untuk hari ini.' : null),
            'susulan' => $hariIni ? null : $this->kehadiran->susulanBerjalan($peserta, today()),
            'diLuarJam' => $this->kehadiran->diLuarJamPresensi(),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaLogin();
        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, today())) {
            return back()->withErrors(['presensi' => $alasan]);
        }
        if ($this->kehadiran->sudahTercatat($peserta, today())) {
            return back()->with('info', 'Anda sudah check-in hari ini.');
        }
        if ($this->kehadiran->izinPenuhDisetujui($peserta, today())) {
            return back()->withErrors(['presensi' => 'Anda memiliki izin penuh yang disetujui untuk hari ini.']);
        }
        if ($susulan = $this->kehadiran->susulanBerjalan($peserta, today())) {
            return back()->withErrors(['presensi' => $susulan->status === PengajuanKehadiran::DINAS_LUAR
                ? 'Hari ini Anda sudah melapor dinas luar. Setelah kembali ke kantor DTI, ajukan presensi susulan.'
                : 'Presensi susulan Anda hari ini sedang menunggu verifikasi mentor, check-in tidak diperlukan.']);
        }
        if ($salahJam = $this->kehadiran->diLuarJamPresensi()) {
            return back()->withErrors(['presensi' => $salahJam]);
        }
        [$lokasi, $salahLokasi] = $this->kehadiran->periksaLokasi($request->only('latitude', 'longitude', 'akurasi'));
        if ($salahLokasi) {
            return back()->withErrors(['presensi' => $salahLokasi]);
        }

        try {
            $presensi = Presensi::create([
                'id_peserta_magang' => $peserta->id_peserta_magang,
                'tanggal' => today()->toDateString(),
                'sumber' => 'REGULER',
                'waktu_checkin' => now(),
                'lat_checkin' => $lokasi['latitude'],
                'long_checkin' => $lokasi['longitude'],
                'akurasi_checkin' => $lokasi['akurasi'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->with('info', 'Anda sudah check-in hari ini.');
        }

        Log::channel('aktivitas')->info('check_in', ['id_presensi' => $presensi->id_presensi, 'id_peserta_magang' => $peserta->id_peserta_magang]);

        return back()->with('sukses', 'Check-in berhasil pukul '.$presensi->waktu_checkin->format('H:i').'.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaLogin();
        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, today())) {
            return back()->withErrors(['presensi' => $alasan]);
        }

        $presensi = $peserta->presensi()->whereDate('tanggal', today())->first();
        if (! $presensi) {
            // Lock the application just as mentor verification does, so a simultaneous
            // approval copies the checkout or the checkout updates the new attendance.
            return DB::transaction(function () use ($peserta, $request) {
                $susulan = $peserta->pengajuanKehadiran()->where('jenis', 'SUSULAN')
                    ->whereDate('tanggal_kegiatan', today())
                    ->whereIn('status', ['Menunggu Verifikasi', 'Disetujui'])
                    ->lockForUpdate()->first();
                if (! $susulan) {
                    return back()->withErrors(['presensi' => 'Anda belum check-in hari ini, check-out tidak dapat dilakukan.']);
                }
                if ($susulan->status === 'Disetujui') {
                    $susulan = $susulan->presensi()->lockForUpdate()->first();
                    if (! $susulan) {
                        return back()->withErrors(['presensi' => 'Data presensi susulan belum tersedia. Muat ulang halaman.']);
                    }
                }
                if ($susulan->waktu_checkout) {
                    return back()->with('info', 'Anda sudah check-out hari ini.');
                }
                $alasanPulang = $this->kehadiran->dataAlasanPulang($request);
                [$lokasi, $salahLokasi] = $this->kehadiran->periksaLokasi($request->only('latitude', 'longitude', 'akurasi'));
                if ($salahLokasi) {
                    return back()->withInput()->withErrors(['presensi' => $salahLokasi]);
                }
                $susulan->update($alasanPulang + [
                    'waktu_checkout' => now(),
                    'lat_checkout' => $lokasi['latitude'],
                    'long_checkout' => $lokasi['longitude'],
                    'akurasi_checkout' => $lokasi['akurasi'],
                ]);
                Log::channel('aktivitas')->info('check_out_susulan', [
                    $susulan instanceof Presensi ? 'id_presensi' : 'id_pengajuan_kehadiran' => $susulan->getKey(),
                ]);

                return back()->with('sukses', $susulan instanceof Presensi
                    ? 'Check-out berhasil dicatat.'
                    : 'Check-out berhasil dicatat. Presensi susulan tetap menunggu verifikasi mentor.');
            });
        }
        if (! $presensi->waktu_checkin) {
            return back()->withErrors(['presensi' => 'Anda belum check-in hari ini, check-out tidak dapat dilakukan.']);
        }
        if ($presensi->waktu_checkout) {
            return back()->with('info', 'Anda sudah check-out hari ini.');
        }
        $alasanPulang = $this->kehadiran->dataAlasanPulang($request);
        [$lokasi, $salahLokasi] = $this->kehadiran->periksaLokasi($request->only('latitude', 'longitude', 'akurasi'));
        if ($salahLokasi) {
            return back()->withInput()->withErrors(['presensi' => $salahLokasi]);
        }

        $presensi->update($alasanPulang + [
            'waktu_checkout' => now(),
            'lat_checkout' => $lokasi['latitude'],
            'long_checkout' => $lokasi['longitude'],
            'akurasi_checkout' => $lokasi['akurasi'],
        ]);
        Log::channel('aktivitas')->info('check_out', ['id_presensi' => $presensi->id_presensi]);

        return back()->with('sukses', 'Check-out berhasil pukul '.$presensi->waktu_checkout->format('H:i').'.');
    }
}
