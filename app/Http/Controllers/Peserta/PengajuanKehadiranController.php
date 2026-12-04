<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKehadiran;
use App\Services\KehadiranService;
use App\Support\Notifikasi;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Pengajuan Izin & Presensi Susulan (UC-09 / UC-11)
 * Presensi susulan dua tahap: lapor dinas luar (foto + lokasi kegiatan) → presensi susulan setelah kembali ke kantor.
 * Aktor  : Peserta Magang
 * Tabel  : pengajuan_kehadiran
 */
class PengajuanKehadiranController extends Controller
{
    public function __construct(private KehadiranService $kehadiran)
    {
    }

    /** Riwayat pengajuan izin & presensi susulan milik peserta beserta hasil verifikasi mentor. */
    public function index(Request $request): View
    {
        $peserta = $this->pesertaLogin();
        abort_unless($peserta, 403, 'Anda belum terdaftar sebagai peserta magang.');

        $pengajuan = $peserta->pengajuanKehadiran()->latest('id_pengajuan_kehadiran')->paginate(15);

        return view('peserta.kehadiran.index', compact('pengajuan'));
    }

    /** Form pengajuan: ?jenis=SUSULAN atau ?jenis=IZIN */
    public function create(Request $request): View
    {
        $peserta = $this->pesertaLogin();
        abort_unless($peserta, 403, 'Anda belum terdaftar sebagai peserta magang.');
        $jenis = $request->query('jenis') === 'IZIN' ? 'IZIN' : 'SUSULAN';

        return view('peserta.kehadiran.create_'.strtolower($jenis), [
            'peserta' => $peserta,
            'alasanTidakBoleh' => $this->kehadiran->alasanTidakBoleh($peserta, today()),
            'sudahHadir' => $this->kehadiran->sudahTercatat($peserta, today()),
            'dinasLuar' => $this->kehadiran->laporanDinasLuar($peserta, today()),
            'adaPengajuanAktif' => $this->kehadiran->adaPengajuanAktif($peserta, today()),
            'diLuarJam' => $this->kehadiran->diLuarJamPresensi(),
            'maksFotoKb' => (int) config('presensi.dinas_luar.maks_foto_kb'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return match ($request->input('jenis')) {
            'IZIN' => $this->simpanIzin($request),
            'DINAS_LUAR' => $this->simpanDinasLuar($request),
            default => $this->simpanSusulan($request),
        };
    }

    /**
     * UC-09 tahap 1: peserta melapor dinas luar DARI LOKASI KEGIATAN — foto bukti, lokasi GPS, dan waktu server dicatat.
     * Lokasi tidak dibatasi radius kantor, tetapi tidak boleh di kantor DTI.
     */
    private function simpanDinasLuar(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaLogin();
        $maksKb = (int) config('presensi.dinas_luar.maks_foto_kb');
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:10', 'max:2000'],
            'foto' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$maksKb],
        ], [
            'alasan.required' => 'Kegiatan dinas luar wajib diisi.',
            'alasan.min' => 'Kegiatan dinas luar minimal 10 karakter.',
            'foto.required' => 'Foto bukti kegiatan dinas luar wajib dilampirkan.',
            'foto.mimes' => 'Foto bukti harus berupa gambar JPG, PNG, atau WEBP.',
            'foto.max' => 'Ukuran foto maksimal '.intdiv($maksKb, 1024).' MB.',
        ]);

        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => $alasan]);
        }
        if ($this->kehadiran->sudahTercatat($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => 'Kehadiran Anda hari ini sudah tercatat, laporan dinas luar tidak diperlukan.']);
        }
        if ($this->kehadiran->izinPenuhDisetujui($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => 'Anda memiliki izin penuh yang disetujui untuk hari ini.']);
        }
        if ($this->kehadiran->adaPengajuanAktif($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => 'Sudah ada laporan dinas luar atau pengajuan izin/susulan untuk hari ini.']);
        }
        if ($salahJam = $this->kehadiran->diLuarJamPresensi()) {
            return back()->withInput()->withErrors(['pengajuan' => $salahJam]);
        }
        [$lokasi, $salahLokasi] = $this->kehadiran->periksaLokasiDinas($request->only('latitude', 'longitude', 'akurasi'));
        if ($salahLokasi) {
            return back()->withInput()->withErrors(['pengajuan' => $salahLokasi]);
        }

        $pengajuan = PengajuanKehadiran::create([
            'id_peserta_magang' => $peserta->id_peserta_magang,
            'jenis' => 'SUSULAN',
            'tanggal_kegiatan' => today()->toDateString(),
            'alasan' => $data['alasan'],
            // disk "local" = storage/app/private: hanya bisa dibuka mentor peserta lewat sistem
            'path_lampiran' => $request->file('foto')->store('dinas-luar/'.$peserta->id_peserta_magang, 'local'),
            'lat_dinas' => $lokasi['latitude'],
            'long_dinas' => $lokasi['longitude'],
            'akurasi_dinas' => $lokasi['akurasi'],
            'waktu_lapor_dinas' => now(),                                                         // waktu server
            'waktu_pengajuan' => now(),
            'status' => PengajuanKehadiran::DINAS_LUAR,
        ]);

        $this->beriTahuMentor($pengajuan, 'laporan dinas luar', 'melapor');

        return redirect()->route('peserta.kehadiran.index')
            ->with('sukses', 'Laporan dinas luar tercatat. Setelah kembali ke kantor DTI hari ini, ajukan presensi susulan.');
    }

    /** UC-09 tahap 2: setelah kembali ke kantor DTI pada hari yang sama, laporan dinas luar diajukan sebagai presensi susulan. */
    private function simpanSusulan(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaLogin();
        $data = $request->validate(['keterangan' => ['nullable', 'string', 'max:2000']]);

        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => $alasan]);
        }
        if ($this->kehadiran->sudahTercatat($peserta, today())) {
            return back()->withInput()->withErrors(['pengajuan' => 'Kehadiran Anda hari ini sudah tercatat, presensi susulan tidak diperlukan.']);   // E2
        }
        $laporan = $this->kehadiran->laporanDinasLuar($peserta, today());
        if (! $laporan) {
            return back()->withInput()->withErrors(['pengajuan' => 'Presensi susulan hanya dapat diajukan jika hari ini Anda sudah melapor dinas luar dari lokasi kegiatan.']);   // E1
        }
        if ($salahJam = $this->kehadiran->diLuarJamPresensi()) {
            return back()->withInput()->withErrors(['pengajuan' => $salahJam]);
        }
        [$lokasi, $salahLokasi] = $this->kehadiran->periksaLokasi($request->only('latitude', 'longitude', 'akurasi'));
        if ($salahLokasi) {
            return back()->withInput()->withErrors(['pengajuan' => $salahLokasi]);                  // E3: harus sudah di kantor DTI
        }

        // where status = 'Dinas Luar' mencegah pengajuan ganda bila tombol ditekan dua kali
        $diubah = PengajuanKehadiran::whereKey($laporan->getKey())->where('status', PengajuanKehadiran::DINAS_LUAR)->update([
            'keterangan' => $data['keterangan'] ?? null,
            'latitude' => $lokasi['latitude'],
            'longitude' => $lokasi['longitude'],
            'akurasi_meter' => $lokasi['akurasi'],
            'waktu_pengajuan' => now(),                                                           // waktu server saat kembali
            'status' => 'Menunggu Verifikasi',
        ]);
        if (! $diubah) {
            return redirect()->route('peserta.kehadiran.index')->with('info', 'Presensi susulan hari ini sudah diajukan.');
        }

        $this->beriTahuMentor($laporan->fresh(), 'presensi susulan');

        return redirect()->route('peserta.kehadiran.index')->with('sukses', 'Presensi susulan berhasil diajukan dan menunggu verifikasi mentor.');
    }

    /**
     * UC-11 langkah 1–8: pengajuan izin ketidakhadiran (tidak hadir seharian) untuk hari ini atau tanggal mendatang.
     * Datang terlambat / pulang lebih awal tidak memakai izin: cukup check-in / check-out seperti biasa.
     */
    private function simpanIzin(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaLogin();
        $data = $request->validate([
            'tanggal_kegiatan' => ['required', 'date', 'after_or_equal:today'],
            'alasan' => ['required', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],      // A2: lampiran opsional
        ], [
            'tanggal_kegiatan.after_or_equal' => 'Izin tidak dapat diajukan untuk tanggal yang sudah lewat.',
            'alasan.required' => 'Alasan izin wajib diisi.',                                     // E5
            'lampiran.mimes' => 'Lampiran harus berupa PDF, JPG, atau PNG.',
            'lampiran.max' => 'Ukuran lampiran maksimal 2 MB.',
        ]);
        $tanggal = Carbon::parse($data['tanggal_kegiatan'])->startOfDay();

        if ($alasan = $this->kehadiran->alasanTidakBoleh($peserta, $tanggal)) {
            return back()->withInput()->withErrors(['pengajuan' => $alasan]);                    // E1, E3
        }
        if ($this->kehadiran->sudahTercatat($peserta, $tanggal)) {
            return back()->withInput()->withErrors(['pengajuan' => 'Anda sudah tercatat hadir pada tanggal tersebut, izin tidak dapat diajukan.']);   // E2
        }
        if ($this->kehadiran->adaPengajuanAktif($peserta, $tanggal)) {
            return back()->withInput()->withErrors(['pengajuan' => 'Sudah ada pengajuan izin/susulan untuk tanggal ini yang belum ditolak.']);
        }

        $pengajuan = PengajuanKehadiran::create([
            'id_peserta_magang' => $peserta->id_peserta_magang,
            'jenis' => 'IZIN',
            'tanggal_kegiatan' => $tanggal->toDateString(),
            'jenis_izin' => 'Penuh',                                                             // kolom ERD; izin selalu sehari penuh
            'alasan' => $data['alasan'],
            'keterangan' => $data['keterangan'] ?? null,
            // disk "local" = storage/app/private: tidak bisa diakses lewat URL publik
            'path_lampiran' => $request->file('lampiran')?->store('izin/'.$peserta->id_peserta_magang, 'local'),
            'waktu_pengajuan' => now(),
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->beriTahuMentor($pengajuan, 'izin');

        return redirect()->route('peserta.kehadiran.index')->with('sukses', 'Pengajuan izin berhasil dikirim dan menunggu verifikasi mentor.');
    }

    private function beriTahuMentor(PengajuanKehadiran $pengajuan, string $label, string $kata = 'mengajukan'): void
    {
        $peserta = $pengajuan->pesertaMagang;
        if ($idMentor = $peserta->mentor?->id_pengguna) {
            Notifikasi::kirim($idMentor, 'PENGAJUAN_KEHADIRAN',
                $peserta->pengguna->nama_lengkap.' '.$kata.' '.$label.' tanggal '.$pengajuan->tanggal_kegiatan->format('d/m/Y').'.',
                'pengajuan_kehadiran', $pengajuan->id_pengajuan_kehadiran);
        }
        Log::channel('aktivitas')->info('pengajuan_kehadiran', ['id' => $pengajuan->id_pengajuan_kehadiran, 'jenis' => $pengajuan->jenis, 'status' => $pengajuan->status]);
    }
}
