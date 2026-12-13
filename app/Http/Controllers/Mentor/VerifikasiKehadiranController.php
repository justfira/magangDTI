<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKehadiran;
use App\Models\Presensi;
use App\Services\KehadiranService;
use App\Support\Notifikasi;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerifikasiKehadiranController extends Controller
{
    public function __construct(private KehadiranService $kehadiran)
    {
    }

    public function index(Request $request): View
    {
        $idMentor = $this->pegawaiLogin()?->id_pegawai;
        $status = in_array($request->query('status'), PengajuanKehadiran::STATUS, true) ? $request->query('status') : null;
        $jenis = in_array($request->query('jenis'), PengajuanKehadiran::JENIS, true) ? $request->query('jenis') : null;

        $query = PengajuanKehadiran::with(['pesertaMagang.pengguna', 'presensi'])
            ->whereHas('pesertaMagang', fn ($q) => $q->where('id_mentor', $idMentor));
        $total = (clone $query)->count();
        $jumlah = (clone $query)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $jumlah[PengajuanKehadiran::DINAS_LUAR] = (clone $query)->where('status', PengajuanKehadiran::DINAS_LUAR)
            ->whereDate('tanggal_kegiatan', '>=', today()->toDateString())->count();

        $pengajuan = $query
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($status === PengajuanKehadiran::DINAS_LUAR, fn ($q) => $q->whereDate('tanggal_kegiatan', '>=', today()->toDateString()))
            ->when($jenis, fn ($q) => $q->where('jenis', $jenis))
            ->orderByRaw("CASE WHEN status = 'Menunggu Verifikasi' THEN 0 ELSE 1 END")
            ->latest('id_pengajuan_kehadiran')
            ->paginate(15)->withQueryString();

        return view('mentor.kehadiran.index', compact('pengajuan', 'jumlah', 'total', 'status', 'jenis'));
    }

    public function setujui(Request $request, PengajuanKehadiran $pengajuanKehadiran): RedirectResponse
    {
        $peserta = $pengajuanKehadiran->pesertaMagang;
        $this->pastikanBimbingan($peserta);
        $data = $request->validate(['catatan_keputusan' => ['nullable', 'string', 'max:2000']]);

        if ($pengajuanKehadiran->status !== 'Menunggu Verifikasi') {
            return back()->withErrors(['verifikasi' => 'Pengajuan ini sudah diverifikasi sebelumnya.']);
        }
        $tanggal = $pengajuanKehadiran->tanggal_kegiatan;
        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, $tanggal)) {
            return back()->withErrors(['verifikasi' => $alasan]);
        }
        if ($this->kehadiran->sudahTercatat($peserta, $tanggal)) {
            return back()->withErrors(['verifikasi' => 'Peserta sudah tercatat hadir pada tanggal tersebut, pengajuan tidak dapat disetujui. Tolak pengajuan ini dengan catatan.']);
        }

        try {
            DB::transaction(function () use ($pengajuanKehadiran, $data) {
                $pengajuanKehadiran = PengajuanKehadiran::whereKey($pengajuanKehadiran->getKey())->lockForUpdate()->firstOrFail();
                if ($pengajuanKehadiran->status !== 'Menunggu Verifikasi') {
                    throw \Illuminate\Validation\ValidationException::withMessages(['verifikasi' => 'Pengajuan ini sudah diverifikasi sebelumnya.']);
                }
                $pengajuanKehadiran->update([
                    'status' => 'Disetujui',
                    'catatan_keputusan' => $data['catatan_keputusan'] ?? null,
                    'waktu_keputusan' => now(),
                ]);
                if ($pengajuanKehadiran->jenis === 'SUSULAN') {
                    Presensi::create([
                        'id_peserta_magang' => $pengajuanKehadiran->id_peserta_magang,
                        'id_pengajuan_kehadiran' => $pengajuanKehadiran->id_pengajuan_kehadiran,
                        'tanggal' => $pengajuanKehadiran->tanggal_kegiatan->toDateString(),
                        'sumber' => 'SUSULAN',
                        'waktu_checkin' => $pengajuanKehadiran->waktu_pengajuan,
                        'lat_checkin' => $pengajuanKehadiran->latitude,
                        'long_checkin' => $pengajuanKehadiran->longitude,
                        'akurasi_checkin' => $pengajuanKehadiran->akurasi_meter,
                        'waktu_checkout' => $pengajuanKehadiran->waktu_checkout,
                        'lat_checkout' => $pengajuanKehadiran->lat_checkout,
                        'long_checkout' => $pengajuanKehadiran->long_checkout,
                        'akurasi_checkout' => $pengajuanKehadiran->akurasi_checkout,
                        'jam_pulang_normal' => $pengajuanKehadiran->jam_pulang_normal,
                        'keperluan_pulang' => $pengajuanKehadiran->keperluan_pulang,
                        'keterangan_pulang' => $pengajuanKehadiran->keterangan_pulang,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['verifikasi' => 'Peserta sudah tercatat hadir pada tanggal tersebut, pengajuan tidak dapat disetujui.']);
        }

        $this->beriTahuPeserta($pengajuanKehadiran, 'disetujui');

        return back()->with('sukses', 'Pengajuan '.strtolower($this->label($pengajuanKehadiran)).' '.$peserta->pengguna->nama_lengkap.' disetujui.');
    }

    public function tolak(Request $request, PengajuanKehadiran $pengajuanKehadiran): RedirectResponse
    {
        $this->pastikanBimbingan($pengajuanKehadiran->pesertaMagang);
        $data = $request->validate(['catatan_keputusan' => ['required', 'string', 'max:2000']],
            ['catatan_keputusan.required' => 'Catatan alasan penolakan wajib diisi.']);

        if ($pengajuanKehadiran->status !== 'Menunggu Verifikasi') {
            return back()->withErrors(['verifikasi' => 'Pengajuan ini sudah diverifikasi sebelumnya.']);
        }
        $pengajuanKehadiran->update([
            'status' => 'Ditolak',
            'catatan_keputusan' => $data['catatan_keputusan'],
            'waktu_keputusan' => now(),
        ]);
        $this->beriTahuPeserta($pengajuanKehadiran, 'ditolak');

        return back()->with('sukses', 'Pengajuan '.strtolower($this->label($pengajuanKehadiran)).' ditolak.');
    }

    public function lampiran(PengajuanKehadiran $pengajuanKehadiran): StreamedResponse
    {
        $this->pastikanBimbingan($pengajuanKehadiran->pesertaMagang);
        $path = $pengajuanKehadiran->path_lampiran;
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Lampiran tidak ditemukan.');

        return Storage::disk('local')->response($path);
    }

    private function label(PengajuanKehadiran $p): string
    {
        return $p->jenis === 'IZIN' ? 'Izin' : 'Presensi susulan';
    }

    private function beriTahuPeserta(PengajuanKehadiran $p, string $hasil): void
    {
        Notifikasi::kirim($p->pesertaMagang->id_pengguna, 'VERIFIKASI_KEHADIRAN',
            $this->label($p).' tanggal '.$p->tanggal_kegiatan->format('d/m/Y').' '.$hasil.' oleh mentor.',
            'pengajuan_kehadiran', $p->id_pengajuan_kehadiran);
        Log::channel('aktivitas')->info('verifikasi_kehadiran', ['id' => $p->id_pengajuan_kehadiran, 'hasil' => $hasil, 'oleh' => auth()->id()]);
    }
}
