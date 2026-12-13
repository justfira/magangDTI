<?php

namespace App\Http\Controllers\KepalaSeksi;

use App\Http\Controllers\Controller;
use App\Models\PenyelesaianMagang;
use App\Models\Pengguna;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use App\Support\Notifikasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PenyelesaianController extends Controller
{
    private const TAB = ['aktif' => 'Sedang Berjalan', 'ditinjau' => 'Waktunya Ditinjau', 'selesai' => 'Selesai', 'semua' => 'Semua'];

    private const HARI_MENJELANG = 14;

    public function index(Request $request): View
    {
        $idSeksi = $this->seksiKasi();
        $tab = in_array($request->query('tab'), array_keys(self::TAB), true) ? $request->query('tab') : 'aktif';

        $peserta = $this->denganRingkasan(PesertaMagang::query()->where('id_seksi', $idSeksi))
            ->when($tab === 'aktif', fn (Builder $q) => $q->where('status_magang', 'Aktif'))
            ->when($tab === 'ditinjau', fn (Builder $q) => $q->where('status_magang', 'Aktif')
                ->whereDate('tanggal_selesai', '<=', today()->addDays(self::HARI_MENJELANG))
                ->whereDoesntHave('penyelesaianMagang', fn (Builder $p) => $p->where(fn (Builder $g) => $this->filterPenghalang($g))))
            ->when($tab === 'selesai', fn (Builder $q) => $q->where('status_magang', 'Selesai'))
            ->when($tab === 'semua', fn (Builder $q) => $q->whereIn('status_magang', ['Aktif', 'Selesai']))
            ->with(['pengguna', 'keputusan.calon', 'mentor.pengguna', 'evaluasiPeserta', 'penyelesaianMagang'])
            ->orderBy('tanggal_selesai')
            ->orderBy('id_peserta_magang')
            ->paginate(10)
            ->withQueryString();

        $penanda = $peserta->getCollection()
            ->mapWithKeys(fn (PesertaMagang $p) => [$p->id_peserta_magang => $this->penandaWaktu($p)]);

        return view('kepala-seksi.penyelesaian.index', [
            'peserta' => $peserta,
            'penanda' => $penanda,
            'tab' => $tab,
            'daftarTab' => self::TAB,
            'hariMenjelang' => self::HARI_MENJELANG,
        ]);
    }

    public function show(Request $request, PesertaMagang $peserta): View
    {
        $this->pastikanSeksiSendiri($peserta);

        $peserta = $this->denganRingkasan(PesertaMagang::query()->whereKey($peserta->id_peserta_magang))
            ->with(['pengguna', 'seksi', 'mentor.pengguna', 'keputusan.calon', 'evaluasiPeserta'])
            ->firstOrFail();

        $riwayat = $peserta->penyelesaianMagang()
            ->with(['kepalaSeksi.pengguna', 'direktur.pengguna'])
            ->latest('id_penyelesaian')
            ->get();

        $evaluasi = $peserta->evaluasiPeserta;
        $peringatanEvaluasi = match (true) {
            $evaluasi === null => 'Mentor belum mengisi evaluasi untuk peserta ini.',
            in_array($evaluasi->status_evaluasi, ['Belum Memenuhi', 'Belum Dinilai'], true) => "Status evaluasi mentor: {$evaluasi->status_evaluasi}.",
            default => null,
        };

        return view('kepala-seksi.penyelesaian.show', [
            'peserta' => $peserta,
            'calon' => $peserta->keputusan?->calon,
            'evaluasi' => $evaluasi,
            'peringatanEvaluasi' => $peringatanEvaluasi,
            'riwayat' => $riwayat,
            'alasanTidakBoleh' => $this->alasanTidakBolehRekomendasi($peserta),
            'infoMasaMagang' => $this->infoMasaMagang($peserta),
        ]);
    }

    public function store(Request $request, PesertaMagang $peserta): RedirectResponse
    {
        $this->pastikanSeksiSendiri($peserta);

        $data = $request->validate([
            'rekomendasi' => ['required', Rule::in(PenyelesaianMagang::REKOMENDASI)],
            'catatan_rekomendasi' => ['required', 'string', 'max:2000'],
        ], [
            'rekomendasi.required' => 'Pilih rekomendasi penyelesaian.',
            'rekomendasi.in' => 'Rekomendasi tidak valid.',
            'catatan_rekomendasi.required' => 'Catatan rekomendasi wajib diisi.',
            'catatan_rekomendasi.max' => 'Catatan rekomendasi maksimal 2000 karakter.',
        ]);

        $penyelesaian = DB::transaction(function () use ($data, $peserta) {
            $terkunci = PesertaMagang::whereKey($peserta->id_peserta_magang)->lockForUpdate()->firstOrFail();
            if ($alasan = $this->alasanTidakBolehRekomendasi($terkunci)) {
                return $alasan;
            }

            if ($data['rekomendasi'] === 'Layak Diselesaikan' && ! $this->evaluasiTuntas($terkunci)) {
                return 'Rekomendasi "Layak Diselesaikan" baru dapat dibuat setelah evaluasi mentor berstatus Memenuhi (jalur Rekrutmen DTI) atau Sudah Dinilai (jalur Institusi). Anda dapat memilih "Perlu Tindak Lanjut" untuk saat ini.';
            }

            $baru = $terkunci->penyelesaianMagang()->create([
                'id_kepala_seksi' => $this->pegawaiLogin()->id_pegawai,
                'rekomendasi' => $data['rekomendasi'],
                'catatan_rekomendasi' => $data['catatan_rekomendasi'],
                'waktu_rekomendasi' => now(),
            ]);

            if ($baru->rekomendasi === 'Layak Diselesaikan') {
                $namaPeserta = $peserta->pengguna?->nama_lengkap ?? 'peserta';
                $this->direkturAktif()->each(fn (Pengguna $direktur) => Notifikasi::kirim(
                    $direktur->id_pengguna,
                    'REKOMENDASI_PENYELESAIAN',
                    "Rekomendasi penyelesaian magang untuk {$namaPeserta} menunggu keputusan Anda.",
                    'penyelesaian_magang',
                    $baru->id_penyelesaian,
                ));
            }

            return $baru;
        });

        if (is_string($penyelesaian)) {
            return back()->withInput()->withErrors(['rekomendasi' => $penyelesaian]);
        }

        Log::channel('aktivitas')->info('penyelesaian_direkomendasikan', [
            'id_penyelesaian' => $penyelesaian->id_penyelesaian,
            'id_peserta_magang' => $peserta->id_peserta_magang,
            'rekomendasi' => $penyelesaian->rekomendasi,
            'oleh' => auth()->id(),
        ]);

        $pesan = $penyelesaian->rekomendasi === 'Layak Diselesaikan'
            ? 'Rekomendasi penyelesaian disimpan dan dikirim ke Direktur.'
            : 'Rekomendasi "Perlu Tindak Lanjut" disimpan. Rekomendasi baru dapat dibuat setelah peserta menindaklanjuti.';

        return redirect()->route('kasi.penyelesaian.show', $peserta)->with('sukses', $pesan);
    }

    private function denganRingkasan(Builder $query): Builder
    {
        return $query->withCount([
            'tugas',
            'tugas as tugas_selesai_count' => fn (Builder $q) => $q->where('status', 'Selesai'),
            'presensi as presensi_count' => fn (Builder $q) => $this->syaratHadir($q),
            'logbook',
            'logbook as logbook_disetujui_count' => fn (Builder $q) => $q->where('status', 'Disetujui'),
        ]);
    }

    private function syaratHadir(Builder $q): Builder
    {
        return $q->whereColumn('presensi.tanggal', '>=', 'peserta_magang.tanggal_mulai')
            ->whereColumn('presensi.tanggal', '<=', 'peserta_magang.tanggal_selesai')
            ->where(fn (Builder $w) => Presensi::syaratHadir($w));
    }

    private function evaluasiTuntas(PesertaMagang $peserta): bool
    {
        $status = $peserta->evaluasiPeserta()->value('status_evaluasi');

        return in_array($status, ['Memenuhi', 'Sudah Dinilai'], true);
    }

    private function alasanTidakBolehRekomendasi(PesertaMagang $peserta): ?string
    {
        if ($peserta->status_magang !== 'Aktif') {
            return "Rekomendasi hanya dapat dibuat untuk peserta berstatus Aktif (status saat ini: {$peserta->status_magang}).";
        }

        $penghalang = $peserta->penyelesaianMagang()
            ->where(fn (Builder $q) => $this->filterPenghalang($q))
            ->latest('id_penyelesaian')
            ->first();

        return match (true) {
            $penghalang === null => null,
            $penghalang->keputusan === 'Disetujui' => 'Penyelesaian magang peserta ini sudah disetujui Direktur.',
            default => 'Peserta ini masih memiliki rekomendasi "Layak Diselesaikan" yang menunggu keputusan Direktur.',
        };
    }

    private function filterPenghalang(Builder $q): Builder
    {
        return $q->where(fn (Builder $q) => $q->where('rekomendasi', 'Layak Diselesaikan')->whereNull('keputusan'))
            ->orWhere('keputusan', 'Disetujui');
    }

    private function penandaWaktu(PesertaMagang $peserta): ?array
    {
        if ($peserta->status_magang !== 'Aktif' || $peserta->tanggal_selesai === null) {
            return null;
        }

        $terhalang = $peserta->penyelesaianMagang->contains(fn (PenyelesaianMagang $p) => ($p->rekomendasi === 'Layak Diselesaikan' && $p->keputusan === null) || $p->keputusan === 'Disetujui');
        if ($terhalang) {
            return null;
        }

        $sisaHari = (int) today()->diffInDays($peserta->tanggal_selesai->copy()->startOfDay(), false);

        return match (true) {
            $sisaHari <= 0 => ['status-peringatan', 'Sudah waktunya ditinjau'],
            $sisaHari <= self::HARI_MENJELANG => ['status-info', "Berakhir dalam {$sisaHari} hari"],
            default => ['status-netral', 'Masih berjalan'],
        };
    }

    private function infoMasaMagang(PesertaMagang $peserta): ?array
    {
        if ($peserta->status_magang !== 'Aktif' || $peserta->tanggal_selesai === null) {
            return null;
        }

        return $peserta->tanggal_selesai->copy()->startOfDay()->gt(today())
            ? ['peringatan', 'Masa magang belum berakhir (berakhir pada '.$peserta->tanggal_selesai->format('d/m/Y').').']
            : ['info', 'Masa magang sudah berakhir, silakan tinjau.'];
    }

    private function seksiKasi(): int
    {
        $idSeksi = $this->pegawaiLogin()?->id_seksi;
        abort_if($idSeksi === null, 403, 'Akun Anda belum terdaftar pada seksi mana pun.');

        return (int) $idSeksi;
    }

    private function pastikanSeksiSendiri(PesertaMagang $peserta): void
    {
        abort_unless($peserta->id_seksi !== null && (int) $peserta->id_seksi === $this->seksiKasi(), 403, 'Peserta ini bukan bagian dari seksi Anda.');
    }

    private function direkturAktif()
    {
        return Pengguna::where('status_akun', 'Aktif')
            ->whereHas('peran', fn (Builder $q) => $q->where('kode_peran', 'DIREKTUR'))
            ->get();
    }
}
