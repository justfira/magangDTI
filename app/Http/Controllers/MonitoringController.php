<?php

namespace App\Http\Controllers;

use App\Models\PenyelesaianMagang;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use App\Models\Seksi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Monitoring Program Magang (UC-16) — SUDAH DIIMPLEMENTASIKAN (hanya-baca).
 * Aktor  : Superadmin, Kepala Seksi, Direktur
 * Tabel  : peserta_magang, presensi, penyelesaian_magang (baca saja)
 *
 * Cakupan (A2): Superadmin & Direktur melihat semua seksi; Kepala Seksi hanya seksinya sendiri,
 * berlaku untuk semua kartu, tabel, dan filter.
 */
class MonitoringController extends Controller
{
    /**
     * Monitoring Program Magang — GET /monitoring
     * Query string: ?seksi={id_seksi}&status={status_magang}
     */
    public function index(Request $request): View
    {
        $seksiKasi = $this->seksiKasi();   // null = lihat semua seksi

        $daftarSeksi = Seksi::query()
            ->when($seksiKasi !== null, fn (Builder $q) => $q->whereKey($seksiKasi))
            ->orderBy('nama_seksi')
            ->get();

        // Filter dari query string; nilai di luar cakupan diabaikan.
        $pilihan = $request->query('seksi');
        $filterSeksi = $seksiKasi ?? (is_string($pilihan) && $daftarSeksi->contains('id_seksi', (int) $pilihan) ? (int) $pilihan : null);
        $filterStatus = in_array($request->query('status'), PesertaMagang::STATUS, true) ? $request->query('status') : null;

        return view('monitoring.index', [
            'ringkasan' => $this->ringkasan($seksiKasi),
            'perSeksi' => $this->perSeksi($seksiKasi),
            'peserta' => $this->daftarPeserta($seksiKasi, $filterSeksi, $filterStatus),
            'daftarSeksi' => $daftarSeksi,
            'daftarStatus' => PesertaMagang::STATUS,
            'filterSeksi' => $filterSeksi,
            'filterStatus' => $filterStatus,
            'cakupanKasi' => $seksiKasi !== null,
        ]);
    }

    /** Kartu ringkasan (semua angka mengikuti cakupan seksi). */
    private function ringkasan(?int $seksiKasi): array
    {
        $peserta = fn () => $this->pesertaDalamCakupan($seksiKasi);
        $penyelesaian = fn () => PenyelesaianMagang::query()
            ->when($seksiKasi !== null, fn (Builder $q) => $q->whereHas('pesertaMagang', fn (Builder $p) => $p->where('id_seksi', $seksiKasi)));

        return [
            'Peserta aktif' => $peserta()->where('status_magang', 'Aktif')->count(),
            'Peserta selesai' => $peserta()->where('status_magang', 'Selesai')->count(),
            'Belum ditempatkan (tanpa mentor)' => $peserta()->whereIn('status_magang', ['Belum Mulai', 'Aktif'])->whereNull('id_mentor')->count(),
            // Sama dengan aturan form rekomendasi Kasi: Aktif & tidak punya 'Layak Diselesaikan' yang menunggu / yang Disetujui.
            'Menunggu rekomendasi Kasi' => $peserta()->where('status_magang', 'Aktif')
                ->whereDoesntHave('penyelesaianMagang', fn (Builder $q) => $q
                    ->where(fn (Builder $q) => $q->where('rekomendasi', 'Layak Diselesaikan')->whereNull('keputusan'))
                    ->orWhere('keputusan', 'Disetujui'))
                ->count(),
            'Menunggu keputusan Direktur' => $penyelesaian()->where('rekomendasi', 'Layak Diselesaikan')->whereNull('keputusan')->count(),
            'Penyelesaian disetujui' => $penyelesaian()->where('keputusan', 'Disetujui')->count(),
            'Penyelesaian ditolak' => $penyelesaian()->where('keputusan', 'Ditolak')->count(),
            'Sertifikat belum diunggah' => $penyelesaian()->where('keputusan', 'Disetujui')->whereNull('path_sertifikat')->count(),
        ];
    }

    /** Jumlah peserta per status untuk tiap seksi (+ baris "Belum ada seksi" untuk cakupan penuh). */
    private function perSeksi(?int $seksiKasi): array
    {
        $kolom = [];
        foreach (PesertaMagang::STATUS as $status) {
            $kolom['pesertaMagang as '.$this->aliasStatus($status)] = fn (Builder $q) => $q->where('status_magang', $status);
        }

        $baris = Seksi::query()
            ->when($seksiKasi !== null, fn (Builder $q) => $q->whereKey($seksiKasi))
            ->withCount($kolom)
            ->orderBy('nama_seksi')
            ->get()
            ->map(fn (Seksi $s) => ['nama' => $s->nama_seksi, 'jumlah' => $this->jumlahPerStatus($s)])
            ->all();

        if ($seksiKasi === null) {
            $tanpaSeksi = PesertaMagang::whereNull('id_seksi')
                ->selectRaw('status_magang, COUNT(*) as jumlah')
                ->groupBy('status_magang')
                ->pluck('jumlah', 'status_magang');
            if ($tanpaSeksi->sum() > 0) {
                $baris[] = [
                    'nama' => 'Belum ada seksi',
                    'jumlah' => collect(PesertaMagang::STATUS)->mapWithKeys(fn ($s) => [$s => (int) ($tanpaSeksi[$s] ?? 0)])->all(),
                ];
            }
        }

        return $baris;
    }

    /** Tabel peserta dengan rekap presensi pada periode, presensi hari ini, dan penyelesaian terakhir (tanpa N+1). */
    private function daftarPeserta(?int $seksiKasi, ?int $filterSeksi, ?string $filterStatus)
    {
        $hariIni = today()->toDateString();

        $halaman = $this->pesertaDalamCakupan($seksiKasi)
            ->when($filterSeksi !== null, fn (Builder $q) => $q->where('id_seksi', $filterSeksi))
            ->when($filterStatus !== null, fn (Builder $q) => $q->where('status_magang', $filterStatus))
            ->with([
                'pengguna',
                'seksi',
                'mentor.pengguna',
                'penyelesaianMagang' => fn ($q) => $q->latest('id_penyelesaian'),
            ])
            ->withCount([
                'presensi as hadir_periode_count' => fn (Builder $q) => $this->syaratHadir($q),
                // Check-in tanpa check-out (bukan susulan) sebelum hari ini: tidak dihitung hadir, perlu dikoreksi.
                'presensi as tanpa_checkout_count' => fn (Builder $q) => $this->dalamPeriode($q, 'presensi.tanggal')
                    ->where('presensi.tanggal', '<', $hariIni)
                    ->whereNull('presensi.id_pengajuan_kehadiran')->where('presensi.sumber', '<>', 'SUSULAN')
                    ->whereNotNull('presensi.waktu_checkin')->whereNull('presensi.waktu_checkout'),
                // Izin yang disetujui mentor, sampai hari ini (izin untuk tanggal mendatang belum dihitung).
                'pengajuanKehadiran as izin_periode_count' => fn (Builder $q) => $this->dalamPeriode($q, 'pengajuan_kehadiran.tanggal_kegiatan')
                    ->where('pengajuan_kehadiran.tanggal_kegiatan', '<=', $hariIni)
                    ->where('jenis', 'IZIN')->where('status', 'Disetujui'),
            ])
            ->withExists([
                'presensi as hadir_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal', today()),
                'presensi as hadir_lengkap_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal', today())->where(fn (Builder $w) => Presensi::syaratHadir($w)),
                'pengajuanKehadiran as izin_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal_kegiatan', today())
                    ->where('jenis', 'IZIN')->where('status', 'Disetujui'),
            ])
            ->orderByRaw("CASE status_magang WHEN 'Aktif' THEN 0 WHEN 'Belum Mulai' THEN 1 WHEN 'Selesai' THEN 2 ELSE 3 END")
            ->orderBy('tanggal_selesai')
            ->paginate(10)
            ->withQueryString();

        $halaman->getCollection()->each(fn (PesertaMagang $p) => $p->setAttribute('rekap_presensi', $this->rekapPresensi($p)));

        return $halaman;
    }

    /**
     * Rekap kehadiran satu peserta dari awal magang sampai hari ini (atau tanggal selesai bila sudah lewat):
     *  - total : hari kerja (config presensi.hari_kerja; belum memperhitungkan libur nasional).
     *            Hari ini baru dihitung bila sudah tuntas (hadir lengkap atau izin), karena hari belum berakhir.
     *  - hadir : presensi lengkap atau susulan (Presensi::syaratHadir).  izin : izin disetujui.
     *  - tanpa_checkout : check-in tanpa check-out.  alpa : sisa hari kerja tanpa catatan apa pun.
     */
    private function rekapPresensi(PesertaMagang $p): array
    {
        $hariIni = today();
        $mulai = $p->tanggal_mulai?->copy()->startOfDay();
        $akhir = $p->tanggal_selesai?->copy()->startOfDay()->min($hariIni)->copy();

        $total = 0;
        if ($mulai && $akhir && $mulai->lte($akhir)) {
            $hariKerja = (array) config('presensi.hari_kerja', [1, 2, 3, 4, 5]);
            for ($t = $mulai->copy(); $t->lte($akhir); $t->addDay()) {
                $total += in_array($t->dayOfWeekIso, $hariKerja, true) ? 1 : 0;
            }
            if ($akhir->isSameDay($hariIni) && in_array($hariIni->dayOfWeekIso, $hariKerja, true)
                && ! $p->hadir_lengkap_hari_ini && ! $p->izin_hari_ini) {
                $total--;
            }
        }

        $hadir = (int) $p->hadir_periode_count;
        $izin = (int) $p->izin_periode_count;
        $tanpaCheckout = (int) $p->tanpa_checkout_count;

        return [
            'total' => $total,
            'hadir' => $hadir,
            'izin' => $izin,
            'tanpa_checkout' => $tanpaCheckout,
            'alpa' => max(0, $total - $hadir - $izin - $tanpaCheckout),
            'persen' => $total > 0 ? min(100, round($hadir / $total * 100, 1)) : null,
        ];
    }

    /** Batasi kolom tanggal pada periode magang peserta (dipakai di subquery withCount). */
    private function dalamPeriode(Builder $q, string $kolom): Builder
    {
        return $q->whereColumn($kolom, '>=', 'peserta_magang.tanggal_mulai')
            ->whereColumn($kolom, '<=', 'peserta_magang.tanggal_selesai');
    }

    /**
     * Syarat satu baris presensi dihitung hadir — disamakan dengan rekap Modul D (KehadiranService::rekapBulanan):
     * lihat Presensi::syaratHadir() (susulan, atau check-in & check-out lengkap); dibatasi pada periode magang peserta.
     */
    private function syaratHadir(Builder $q): Builder
    {
        return $q->whereColumn('presensi.tanggal', '>=', 'peserta_magang.tanggal_mulai')
            ->whereColumn('presensi.tanggal', '<=', 'peserta_magang.tanggal_selesai')
            ->where(fn (Builder $w) => Presensi::syaratHadir($w));
    }

    private function pesertaDalamCakupan(?int $seksiKasi): Builder
    {
        return PesertaMagang::query()->when($seksiKasi !== null, fn (Builder $q) => $q->where('id_seksi', $seksiKasi));
    }

    /** id_seksi bila yang login Kepala Seksi (403 bila belum punya seksi); null untuk Superadmin/Direktur. */
    private function seksiKasi(): ?int
    {
        if (! auth()->user()->punyaPeran('KEPALA_SEKSI')) {
            return null;
        }
        $idSeksi = $this->pegawaiLogin()?->id_seksi;
        abort_if($idSeksi === null, 403, 'Akun Anda belum terdaftar pada seksi mana pun.');

        return (int) $idSeksi;
    }

    private function aliasStatus(string $status): string
    {
        return 'status_'.str_replace(' ', '_', strtolower($status)).'_count';
    }

    private function jumlahPerStatus(Seksi $seksi): array
    {
        return collect(PesertaMagang::STATUS)->mapWithKeys(fn ($s) => [$s => (int) $seksi->{$this->aliasStatus($s)}])->all();
    }
}
