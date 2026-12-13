<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\EvaluasiPeserta;
use App\Models\Pengguna;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use App\Support\Notifikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluasiController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $pegawai = $this->pegawaiLogin();
        if (! $pegawai) {
            return redirect()->route('dashboard')->with('info', 'Halaman ini memerlukan akun mentor dengan data pegawai.');
        }

        $semua = PesertaMagang::where('id_mentor', $pegawai->id_pegawai)
            ->with(['pengguna', 'keputusan.calon.pengajuan', 'evaluasiPeserta'])
            ->withCount([
                'tugas',
                'tugas as tugas_selesai_count' => fn ($q) => $q->where('status', 'Selesai'),
            ])
            ->orderByRaw("CASE WHEN status_magang = 'Aktif' THEN 0 ELSE 1 END")
            ->orderByDesc('id_peserta_magang')
            ->get();

        $ringkasan = [
            'total' => $semua->count(),
            'aktif' => $semua->where('status_magang', 'Aktif')->count(),
            'selesai_dinilai' => $semua->filter(
                fn (PesertaMagang $p) => in_array($p->evaluasiPeserta?->status_evaluasi, ['Memenuhi', 'Sudah Dinilai'], true)
            )->count(),
            'belum_tuntas' => $semua->filter(
                fn (PesertaMagang $p) => ! in_array($p->evaluasiPeserta?->status_evaluasi, ['Memenuhi', 'Sudah Dinilai'], true)
            )->count(),
        ];

        $cari = trim((string) $request->query('cari', ''));
        $filterJalur = $request->query('jalur');
        $filterStatus = $request->query('status');

        $pesertaBimbingan = $semua->filter(function (PesertaMagang $p) use ($cari, $filterJalur, $filterStatus) {
            $calon = $p->calonPeserta();
            $pengajuan = $calon?->pengajuan;
            $jalur = $pengajuan?->jalur;
            $statusEv = $p->evaluasiPeserta?->status_evaluasi ?? 'Belum Dievaluasi';

            if ($cari !== '') {
                $teks = mb_strtolower(implode(' ', array_filter([
                    $p->pengguna?->nama_lengkap,
                    $calon?->nomor_induk_pendidikan,
                    $calon?->institusi_asal,
                    $pengajuan?->nama_institusi,
                ])));
                if (! str_contains($teks, mb_strtolower($cari))) {
                    return false;
                }
            }

            if (in_array($filterJalur, ['DTI', 'INSTITUSI'], true) && $jalur !== $filterJalur) {
                return false;
            }

            if ($filterStatus !== null && $filterStatus !== '' && $statusEv !== $filterStatus) {
                return false;
            }

            return true;
        })->values();

        return view('mentor.evaluasi.index', compact('pesertaBimbingan', 'ringkasan'));
    }

    public function edit(Request $request, PesertaMagang $peserta): View|RedirectResponse
    {
        $this->pastikanBimbingan($peserta);

        if ($peserta->status_magang !== 'Aktif') {
            return redirect()->route('mentor.evaluasi.index')
                ->with('info', 'Evaluasi hanya dapat dicatat atau diperbarui untuk peserta berstatus Aktif.');
        }

        $peserta->load(['pengguna', 'keputusan.calon.pengajuan', 'evaluasiPeserta', 'tugas']);
        $jalur = $peserta->keputusan?->calon?->pengajuan?->jalur;
        abort_unless(in_array($jalur, ['DTI', 'INSTITUSI'], true), 404, 'Jalur pengajuan peserta tidak ditemukan.');

        $jumlahPresensiHadir = $peserta->presensi()
            ->where(fn ($q) => Presensi::syaratHadir($q))
            ->count();
        $jumlahLogbookDisetujui = $peserta->logbook()
            ->where('status', 'Disetujui')
            ->count();
        $jumlahLogbookTotal = $peserta->logbook()->count();

        return view('mentor.evaluasi.edit', compact(
            'peserta',
            'jalur',
            'jumlahPresensiHadir',
            'jumlahLogbookDisetujui',
            'jumlahLogbookTotal',
        ));
    }

    public function update(Request $request, PesertaMagang $peserta): RedirectResponse
    {
        $this->pastikanBimbingan($peserta);

        if ($peserta->status_magang !== 'Aktif') {
            return redirect()->route('mentor.evaluasi.index')
                ->with('info', 'Evaluasi hanya dapat dicatat atau diperbarui untuk peserta berstatus Aktif.');
        }

        $jalur = $peserta->keputusan?->calon?->pengajuan?->jalur;
        abort_unless(in_array($jalur, ['DTI', 'INSTITUSI'], true), 404, 'Jalur pengajuan peserta tidak ditemukan.');

        $evaluasiLama = $peserta->evaluasiPeserta;
        $statusLama = $evaluasiLama?->status_evaluasi;

        if ($jalur === 'DTI') {
            $data = $request->validate([
                'status_evaluasi' => ['required', Rule::in(EvaluasiPeserta::STATUS_DTI)],
                'catatan' => ['required_if:status_evaluasi,Belum Memenuhi', 'nullable', 'string', 'max:2000'],
            ], [
                'status_evaluasi.required' => 'Status evaluasi wajib dipilih.',
                'status_evaluasi.in' => 'Status evaluasi tidak sesuai dengan jalur Rekrutmen DTI.',
                'catatan.required_if' => 'Catatan pemenuhan tugas wajib diisi apabila status Belum Memenuhi.',
                'catatan.max' => 'Catatan maksimal 2000 karakter.',
            ]);
        } else {
            $wajibDokumen = $request->input('status_evaluasi') === 'Sudah Dinilai'
                && empty($evaluasiLama?->path_dokumen_evaluasi);

            $data = $request->validate([
                'status_evaluasi' => ['required', Rule::in(EvaluasiPeserta::STATUS_INSTITUSI)],
                'dokumen_evaluasi' => [
                    $wajibDokumen ? 'required' : 'nullable',
                    'file',
                    'mimes:pdf,doc,docx,jpg,jpeg,png',
                    'max:5120',
                ],
                'catatan' => ['nullable', 'string', 'max:2000'],
            ], [
                'status_evaluasi.required' => 'Status penilaian wajib dipilih.',
                'status_evaluasi.in' => 'Status penilaian tidak sesuai dengan jalur Institusi.',
                'dokumen_evaluasi.required' => 'Dokumen hasil evaluasi wajib diunggah untuk status Sudah Dinilai.',
                'dokumen_evaluasi.file' => 'Berkas dokumen evaluasi tidak valid.',
                'dokumen_evaluasi.mimes' => 'Dokumen evaluasi harus berformat PDF, DOC, DOCX, JPG, JPEG, atau PNG.',
                'dokumen_evaluasi.max' => 'Ukuran dokumen evaluasi maksimal 5 MB.',
                'catatan.max' => 'Catatan maksimal 2000 karakter.',
            ]);
        }

        $pathLama = $evaluasiLama?->path_dokumen_evaluasi;
        $pathBaru = null;
        $pathDokumen = $jalur === 'INSTITUSI' ? $pathLama : null;

        if ($jalur === 'INSTITUSI' && $request->hasFile('dokumen_evaluasi')) {
            $pathBaru = $request->file('dokumen_evaluasi')->store('evaluasi-peserta', 'local');
            $pathDokumen = $pathBaru;
        }

        try {
            $evaluasi = DB::transaction(fn () => EvaluasiPeserta::updateOrCreate(
                ['id_peserta_magang' => $peserta->id_peserta_magang],
                [
                    'status_evaluasi' => $data['status_evaluasi'],
                    'catatan' => $data['catatan'] ?? null,
                    'path_dokumen_evaluasi' => $pathDokumen,
                    'waktu_evaluasi' => now(),
                ],
            ));
        } catch (\Throwable $e) {
            if ($pathBaru && Storage::disk('local')->exists($pathBaru)) {
                Storage::disk('local')->delete($pathBaru);
            }
            throw $e;
        }

        if ($pathBaru && $pathLama && $pathLama !== $pathBaru) {
            if (Storage::disk('local')->exists($pathLama)) {
                Storage::disk('local')->delete($pathLama);
            }
            if (Storage::disk('public')->exists($pathLama)) {
                Storage::disk('public')->delete($pathLama);
            }
        }

        Notifikasi::kirim(
            $peserta->id_pengguna,
            'EVALUASI_PESERTA',
            'Hasil evaluasi magang Anda telah dicatat oleh mentor dengan status '.$evaluasi->status_evaluasi.'.',
            'evaluasi_peserta',
            $evaluasi->id_evaluasi,
        );

        $this->beritahuKepalaSeksi($peserta, $statusLama, $evaluasi->status_evaluasi);

        return redirect()->route('mentor.evaluasi.index')->with('sukses', 'Evaluasi peserta berhasil disimpan.');
    }

    private function beritahuKepalaSeksi(PesertaMagang $peserta, ?string $statusLama, string $statusBaru): void
    {
        $pesan = match (true) {
            $statusBaru === 'Belum Memenuhi' && $statusLama !== 'Belum Memenuhi' => 'dinyatakan Belum Memenuhi oleh mentor dan perlu ditindaklanjuti.',
            $statusBaru === 'Memenuhi' && $statusLama === 'Belum Memenuhi' => 'kini dinyatakan Memenuhi oleh mentor.',
            default => null,
        };

        if ($pesan === null || $peserta->id_seksi === null) {
            return;
        }

        $namaPeserta = $peserta->pengguna?->nama_lengkap ?? 'Peserta';

        Pengguna::where('status_akun', 'Aktif')
            ->whereHas('peran', fn ($q) => $q->where('kode_peran', 'KEPALA_SEKSI'))
            ->whereHas('pegawai', fn ($q) => $q->where('id_seksi', $peserta->id_seksi))
            ->get()
            ->each(fn (Pengguna $kasi) => Notifikasi::kirim(
                $kasi->id_pengguna,
                'EVALUASI_PESERTA_KASI',
                "Evaluasi {$namaPeserta} {$pesan}",
                'peserta_magang',
                $peserta->id_peserta_magang,
            ));
    }

    public function dokumen(PesertaMagang $peserta): StreamedResponse
    {
        $this->pastikanBimbingan($peserta);

        $path = $peserta->evaluasiPeserta?->path_dokumen_evaluasi;
        abort_unless($path, 404, 'Dokumen evaluasi tidak ditemukan.');

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404, 'Dokumen evaluasi tidak ditemukan.');
    }
}
