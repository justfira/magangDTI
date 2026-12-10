<?php

namespace App\Http\Controllers;

use App\Models\PenyelesaianMagang;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use App\Models\Seksi;
use App\Support\EksporXlsxSederhana;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Monitoring Program Magang (UC-16) — SUDAH DIIMPLEMENTASIKAN (hanya-baca), termasuk ekspor Excel laporan bulanan.
 * Aktor  : Superadmin, Kepala Seksi, Direktur
 * Tabel  : peserta_magang, presensi, penyelesaian_magang (baca saja)
 *
 * Cakupan (A2): Superadmin & Direktur melihat semua seksi; Kepala Seksi hanya seksinya sendiri,
 * berlaku untuk semua kartu, tabel, dan filter.
 */
class MonitoringController extends Controller
{
    /** Batas ekspor Excel per pengguna per menit. */
    private const EKSPOR_PER_MENIT = 10;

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
            // Pilihan tahun laporan: dari tahun mulai magang paling awal (dalam cakupan) sampai tahun ini.
            'tahunAwalLaporan' => min(now()->year, max(2000, (int) (Carbon::parse(
                $this->pesertaDalamCakupan($seksiKasi)->min('tanggal_mulai') ?? now()
            )->year))),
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
        $query = $this->pesertaDalamCakupan($seksiKasi)
            ->when($filterSeksi !== null, fn (Builder $q) => $q->where('id_seksi', $filterSeksi))
            ->when($filterStatus !== null, fn (Builder $q) => $q->where('status_magang', $filterStatus))
            ->with([
                'pengguna',
                'seksi',
                'mentor.pengguna',
                'penyelesaianMagang' => fn ($q) => $q->latest('id_penyelesaian'),
            ]);

        $halaman = $this->denganRekap($query)
            ->orderByRaw("CASE status_magang WHEN 'Aktif' THEN 0 WHEN 'Belum Mulai' THEN 1 WHEN 'Selesai' THEN 2 ELSE 3 END")
            ->orderBy('tanggal_selesai')
            ->paginate(10)
            ->withQueryString();

        $halaman->getCollection()->each(fn (PesertaMagang $p) => $p->setAttribute('rekap_presensi', $this->rekapPresensi($p)));

        return $halaman;
    }

    /**
     * Ekspor Excel laporan bulanan — GET /monitoring/ekspor?bulan=YYYY-MM
     * Cakupan sama dengan halaman Monitoring (Kepala Seksi hanya seksinya). Peserta = yang periode magangnya
     * beririsan dengan bulan itu; presensi dihitung hanya untuk tanggal di dalam bulan itu, memakai logika rekap
     * yang sama dengan layar (denganRekap + rekapPresensi).
     */
    public function ekspor(Request $request): BinaryFileResponse|RedirectResponse
    {
        $seksiKasi = $this->seksiKasi();
        // Dari form: pilihan "bln" (01–12) + "tahun"; tetap menerima ?bulan=YYYY-MM secara langsung.
        $masukan = $request->query('bulan');
        if ($masukan === null && $request->hasAny(['bln', 'tahun'])) {
            $masukan = is_string($request->query('tahun')) && is_string($request->query('bln'))
                ? $request->query('tahun').'-'.$request->query('bln') : '';
        }
        $masukan ??= now()->format('Y-m');
        $bulan = $this->bacaBulan($masukan);
        if ($bulan === null) {
            return redirect()->route('monitoring')
                ->withInput(['bulan' => is_string($masukan) ? mb_substr($masukan, 0, 20) : ''])
                ->withErrors(['bulan' => 'Bulan laporan tidak valid. Pilih bulan dengan format YYYY-MM, paling lambat bulan ini.']);
        }

        // Batas frekuensi: maksimal EKSPOR_PER_MENIT ekspor per pengguna per menit (tanpa menambah middleware route).
        $kunci = 'ekspor-monitoring:'.auth()->id();
        if (RateLimiter::tooManyAttempts($kunci, self::EKSPOR_PER_MENIT)) {
            return redirect()->route('monitoring')->withInput(['bulan' => $bulan->format('Y-m')])
                ->with('gagal', 'Terlalu sering mengekspor. Silakan coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.');
        }
        RateLimiter::hit($kunci, 60);

        $awal = $bulan->copy()->startOfMonth();
        $akhir = $bulan->copy()->endOfMonth()->startOfDay();
        $namaBulan = $bulan->copy()->locale('id')->translatedFormat('F Y');

        $query = $this->pesertaDalamCakupan($seksiKasi)
            ->whereDate('tanggal_mulai', '<=', $akhir)
            ->whereDate('tanggal_selesai', '>=', $awal)
            ->with([
                'pengguna',
                'seksi',
                'mentor.pengguna',
                'keputusan.calon',
                'penyelesaianMagang' => fn ($q) => $q->latest('id_penyelesaian'),
            ]);
        $peserta = $this->denganRekap($query, $awal, $akhir)->get()
            ->each(fn (PesertaMagang $p) => $p->setAttribute('rekap_presensi', $this->rekapPresensi($p, $awal, $akhir)))
            ->sortBy(fn (PesertaMagang $p) => mb_strtolower(($p->seksi?->nama_seksi ?? '~').'|'.($p->pengguna?->nama_lengkap ?? '')))
            ->values();

        if ($peserta->isEmpty()) {
            return redirect()->route('monitoring')->withInput(['bulan' => $bulan->format('Y-m')])
                ->with('info', "Tidak ada peserta magang pada {$namaBulan}, jadi laporan tidak dibuat.");
        }

        $namaSeksi = $seksiKasi !== null ? (Seksi::find($seksiKasi)?->nama_seksi ?? 'Seksi') : null;
        $path = tempnam(sys_get_temp_dir(), 'rekap');
        try {
            $ringkasan = $this->sheetRingkasan($peserta, $namaBulan, $namaSeksi);
            $rekap = $this->sheetRekap($peserta);
            (new EksporXlsxSederhana)
                ->tambahSheet('Ringkasan', $ringkasan['baris'], [24, 20, 22, 20, 24], 0, $ringkasan['gabung'], $ringkasan['tinggi'], false)
                ->tambahSheet('Rekap Peserta', $rekap, [6, 26, 24, 24, 22, 14, 14, 18, 7, 7, 7, 7, 14, 24, 20], 1, [],
                    // Baris header 34 pt; baris data 34 pt (cukup untuk dua baris teks yang dibungkus).
                    [1 => 34] + array_fill(2, max(1, count($rekap) - 1), 34), false)
                ->simpan($path);
        } catch (Throwable $e) {
            @unlink($path);
            report($e);

            return redirect()->route('monitoring')->withInput(['bulan' => $bulan->format('Y-m')])
                ->with('gagal', 'Laporan Excel gagal dibuat. Silakan coba lagi.');
        }

        Log::channel('aktivitas')->info('monitoring_diekspor', [
            'bulan' => $bulan->format('Y-m'),
            'cakupan' => $namaSeksi ?? 'Seluruh peserta',
            'baris' => $peserta->count(),
            'oleh' => auth()->id(),
        ]);

        $namaBerkas = 'rekap-monitoring-'.$bulan->format('Y-m').($namaSeksi ? '-'.Str::slug($namaSeksi) : '').'.xlsx';

        return response()->download($path, $namaBerkas, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** "YYYY-MM" yang sah, tidak sebelum 2000 dan tidak setelah bulan ini → awal bulan; selain itu null. */
    private function bacaBulan(mixed $teks): ?Carbon
    {
        if (! is_string($teks) || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $teks, $m)) {
            return null;
        }
        $bulan = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay();

        return $bulan->year < 2000 || $bulan->gt(now()->startOfMonth()) ? null : $bulan;
    }

    /**
     * Sheet "Ringkasan" bergaya laporan (kolom A–E): pita judul, tabel Informasi Laporan, tabel Rekap Kehadiran
     * mendatar dengan angka besar, dan kotak Catatan. Mengembalikan ['baris', 'gabung', 'tinggi'].
     */
    private function sheetRingkasan($peserta, string $namaBulan, ?string $namaSeksi): array
    {
        $rekap = $peserta->pluck('rekap_presensi');
        $persen = $rekap->pluck('persen')->filter(fn ($v) => $v !== null);
        $pengguna = auth()->user();

        $baris = [];
        $gabung = [];
        $tinggi = [];
        // Satu baris yang digabung A–E (sel B–E diberi gaya yang sama agar bingkai/latar tampil utuh).
        $penuh = function (string $teks, string $gaya, ?float $t = null) use (&$baris, &$gabung, &$tinggi) {
            $baris[] = array_merge([['v' => $teks, 's' => $gaya]], array_fill(0, 4, ['v' => null, 's' => $gaya]));
            $n = count($baris);
            $gabung[] = "A{$n}:E{$n}";
            if ($t) {
                $tinggi[$n] = $t;
            }
        };
        // Baris "label | isi" dengan isi digabung B–E.
        $info = function (string $label, mixed $isi, string $gaya = 'nilai') use (&$baris, &$gabung, &$tinggi) {
            $baris[] = array_merge([['v' => $label, 's' => 'label'], ['v' => $isi, 's' => $gaya]], array_fill(0, 3, ['v' => null, 's' => $gaya]));
            $n = count($baris);
            $gabung[] = "B{$n}:E{$n}";
            $tinggi[$n] = 22;
        };
        $kosong = function (float $t = 10) use (&$baris, &$tinggi) {
            $baris[] = [];
            $tinggi[count($baris)] = $t;
        };

        $penuh('LAPORAN REKAP BULANAN MONITORING PROGRAM MAGANG', 'pita', 32);
        $penuh('Direktorat Teknologi Informasi  ·  Universitas Andalas', 'subjudul', 20);
        $kosong(12);

        $penuh('Informasi Laporan', 'bagian', 22);
        $info('Periode', $namaBulan);
        $info('Dibuat pada', now(), 'nilai-waktu');
        $info('Dibuat oleh', ($pengguna?->nama_lengkap ?? '-').' ('.($pengguna?->peran?->nama_peran ?? '-').')');
        $info('Cakupan', $namaSeksi ? 'Seksi '.$namaSeksi : 'Seluruh peserta');
        $info('Jumlah peserta', $peserta->count().' orang');
        $kosong(14);

        $penuh('Rekap Kehadiran Bulan Ini', 'bagian', 22);
        $baris[] = array_map(fn ($j) => ['v' => $j, 's' => 'header'],
            ['Hadir (H)', 'Izin (I)', 'Tanpa Check-out (T)', 'Alpa (A)', 'Rata-rata Kehadiran']);
        $tinggi[count($baris)] = 30;
        $baris[] = [
            ['v' => $rekap->sum('hadir'), 's' => 'angka-besar'],
            ['v' => $rekap->sum('izin'), 's' => 'angka-besar'],
            ['v' => $rekap->sum('tanpa_checkout'), 's' => 'angka-besar'],
            ['v' => $rekap->sum('alpa'), 's' => 'angka-besar'],
            $persen->isNotEmpty() ? ['v' => $persen->avg() / 100, 's' => 'persen-besar'] : ['v' => '–', 's' => 'angka-besar'],
        ];
        $tinggi[count($baris)] = 34;
        $kosong(14);

        $penuh('Catatan', 'bagian', 22);
        $penuh('•  Libur nasional belum diperhitungkan dalam persentase kehadiran.', 'kotak-catatan', 22);
        $penuh('•  H = hadir (absen masuk dan pulang, atau absen susulan disetujui)  ·  I = izin disetujui mentor  ·  '
            .'T = absen masuk tanpa absen pulang  ·  A = hari kerja tanpa absen maupun izin.', 'kotak-catatan', 36);
        $penuh('•  Persentase = hari hadir dibagi hari kerja (Senin–Jumat) dalam bulan ini selama masa magang, sampai hari ini. '
            .'Rata-rata dihitung dari peserta yang sudah memiliki hari kerja pada bulan ini.', 'kotak-catatan', 36);

        return ['baris' => $baris, 'gabung' => $gabung, 'tinggi' => $tinggi];
    }

    private function sheetRekap($peserta): array
    {
        $judul = ['No', 'Nama', 'Institusi', 'Seksi', 'Mentor', 'Tanggal Mulai', 'Tanggal Selesai', 'Status Magang',
            'H', 'I', 'T', 'A', 'Persentase Kehadiran', 'Status Penyelesaian', 'Nomor Sertifikat'];
        $baris = [array_map(fn ($j) => ['v' => $j, 's' => 'header'], $judul)];

        foreach ($peserta as $i => $p) {
            $r = $p->rekap_presensi;
            $akhir = $p->penyelesaianMagang->first();
            $sel = fn ($v) => ['v' => $v, 's' => 'sel-bungkus'];
            $baris[] = [
                ['v' => $i + 1, 's' => 'angka'],
                $sel($p->pengguna?->nama_lengkap ?? '-'),
                $sel($p->keputusan?->calon?->institusi_asal ?? '-'),
                $sel($p->seksi?->nama_seksi ?? 'Belum ditetapkan'),
                $sel($p->mentor?->pengguna?->nama_lengkap ?? 'Belum ditetapkan'),
                ['v' => $p->tanggal_mulai, 's' => 'tanggal'],
                ['v' => $p->tanggal_selesai, 's' => 'tanggal'],
                $sel($p->statusBerdasarkanTanggal()),
                ['v' => $r['hadir'], 's' => 'angka'],
                ['v' => $r['izin'], 's' => 'angka'],
                ['v' => $r['tanpa_checkout'], 's' => 'angka'],
                ['v' => $r['alpa'], 's' => 'angka'],
                ['v' => $r['persen'] === null ? null : $r['persen'] / 100, 's' => 'persen'],
                $sel(match (true) {
                    $akhir === null => 'Belum direkomendasikan',
                    $akhir->keputusan === 'Disetujui' => 'Disetujui',
                    $akhir->keputusan === 'Ditolak' => 'Ditolak',
                    default => $akhir->rekomendasi,
                }),
                $sel($akhir?->nomor_sertifikat),
            ];
        }

        return $baris;
    }

    /**
     * Menambahkan hitungan rekap presensi ke query peserta (dipakai layar Monitoring & ekspor bulanan).
     * Tanpa $awal/$akhir: seluruh periode magang (tampilan layar). Dengan $awal/$akhir: hanya tanggal di rentang itu.
     */
    private function denganRekap(Builder $query, ?Carbon $awal = null, ?Carbon $akhir = null): Builder
    {
        $hariIni = today()->toDateString();
        $batas = fn (Builder $q, string $kolom) => $this->dalamPeriode($q, $kolom)
            ->when($awal, fn (Builder $q) => $q->where($kolom, '>=', $awal->toDateString()))
            ->when($akhir, fn (Builder $q) => $q->where($kolom, '<=', $akhir->toDateString()));

        return $query
            ->withCount([
                // Hadir: definisi bersama Modul D (Presensi::syaratHadir), dibatasi periode magang.
                'presensi as hadir_periode_count' => fn (Builder $q) => $batas($q, 'presensi.tanggal')
                    ->where(fn (Builder $w) => Presensi::syaratHadir($w)),
                // Check-in tanpa check-out (bukan susulan) sebelum hari ini: tidak dihitung hadir, perlu dikoreksi.
                'presensi as tanpa_checkout_count' => fn (Builder $q) => $batas($q, 'presensi.tanggal')
                    ->where('presensi.tanggal', '<', $hariIni)
                    ->whereNull('presensi.id_pengajuan_kehadiran')->where('presensi.sumber', '<>', 'SUSULAN')
                    ->whereNotNull('presensi.waktu_checkin')->whereNull('presensi.waktu_checkout'),
                // Izin yang disetujui mentor, sampai hari ini (izin untuk tanggal mendatang belum dihitung).
                'pengajuanKehadiran as izin_periode_count' => fn (Builder $q) => $batas($q, 'pengajuan_kehadiran.tanggal_kegiatan')
                    ->where('pengajuan_kehadiran.tanggal_kegiatan', '<=', $hariIni)
                    ->where('jenis', 'IZIN')->where('status', 'Disetujui'),
            ])
            ->withExists([
                'presensi as hadir_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal', today()),
                'presensi as hadir_lengkap_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal', today())->where(fn (Builder $w) => Presensi::syaratHadir($w)),
                'pengajuanKehadiran as izin_hari_ini' => fn (Builder $q) => $q->whereDate('tanggal_kegiatan', today())
                    ->where('jenis', 'IZIN')->where('status', 'Disetujui'),
            ])
            // Tanggal penyelesaian disetujui Direktur: hari kerja sesudahnya tidak lagi dihitung (bukan alpa).
            ->withMax(['penyelesaianMagang as waktu_disetujui' => fn (Builder $q) => $q->where('keputusan', 'Disetujui')], 'waktu_keputusan');
    }

    /**
     * Rekap kehadiran satu peserta dari awal magang sampai hari ini (atau tanggal selesai bila sudah lewat),
     * dipersempit ke rentang $awal–$akhir bila diberikan (ekspor bulanan):
     *  - total : hari kerja (config presensi.hari_kerja; belum memperhitungkan libur nasional).
     *            Hari ini baru dihitung bila sudah tuntas (hadir lengkap atau izin), karena hari belum berakhir.
     *  - hadir : presensi lengkap atau susulan (Presensi::syaratHadir).  izin : izin disetujui.
     *  - tanpa_checkout : check-in tanpa check-out.  alpa : sisa hari kerja tanpa catatan apa pun.
     */
    private function rekapPresensi(PesertaMagang $p, ?Carbon $awal = null, ?Carbon $akhir = null): array
    {
        $hariIni = today();
        $mulai = $p->tanggal_mulai?->copy()->startOfDay();
        if ($mulai && $awal) {
            $mulai = $mulai->max($awal)->copy();
        }
        $akhir = $p->tanggal_selesai?->copy()->startOfDay()->min($hariIni)->min($akhir ?? $hariIni)->copy();
        // Selesai lebih awal (disetujui Direktur sebelum tanggal_selesai): hitungan berhenti di tanggal persetujuan.
        // Catatan: status "Dihentikan" belum punya tanggal di database, jadi belum bisa dibatasi dengan cara ini.
        if ($akhir && $p->waktu_disetujui) {
            $akhir = $akhir->min(Carbon::parse($p->waktu_disetujui)->startOfDay())->copy();
        }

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
