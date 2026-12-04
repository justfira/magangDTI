<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\PesertaMagang;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Peserta Bimbingan (Mentor)
 * Aktor  : Mentor DTI
 * Tabel  : peserta_magang, seksi, pegawai, pengguna, keputusan_penerimaan, calon_peserta, pengajuan
 *
 * Menampilkan daftar peserta magang yang ditempatkan di bawah bimbingan
 * mentor yang sedang login (peserta_magang.id_mentor = pegawai.id_pegawai).
 */
class PesertaBimbinganController extends Controller
{
    /**
     * Peserta Bimbingan — GET /mentor/peserta-bimbingan
     *
     * Mengambil hanya peserta magang milik mentor yang sedang login,
     * lengkap dengan filter status, jalur, pencarian, dan pagination.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $pegawai = $this->pegawaiLogin();
        if (! $pegawai) {
            return redirect()
                ->route('dashboard')
                ->with('info', 'Halaman ini memerlukan akun mentor dengan data pegawai.');
        }

        $pegawai->loadMissing('seksi:id_seksi,nama_seksi');

        $cari = $request->string('cari')->trim()->value();
        $status = in_array($request->query('status'), PesertaMagang::STATUS, true)
            ? $request->query('status')
            : null;
        $jalur = in_array($request->query('jalur'), ['DTI', 'INSTITUSI'], true)
            ? $request->query('jalur')
            : null;

        // Ringkasan statistik khusus peserta bimbingan milik mentor login
        $statStatus = PesertaMagang::where('id_mentor', $pegawai->id_pegawai)
            ->selectRaw('status_magang, COUNT(*) as jumlah')
            ->groupBy('status_magang')
            ->pluck('jumlah', 'status_magang');

        $ringkasan = [
            'total'       => (int) $statStatus->sum(),
            'aktif'       => (int) ($statStatus['Aktif'] ?? 0),
            'belum_mulai' => (int) ($statStatus['Belum Mulai'] ?? 0),
            'selesai'     => (int) ($statStatus['Selesai'] ?? 0),
        ];

        $pesertaBimbingan = PesertaMagang::where('id_mentor', $pegawai->id_pegawai)
            ->with([
                'pengguna:id_pengguna,nama_lengkap,email,status_akun',
                'seksi:id_seksi,nama_seksi',
                'ditetapkanOleh:id_pegawai,id_pengguna',
                'ditetapkanOleh.pengguna:id_pengguna,nama_lengkap',
                'keputusan:id_keputusan,id_calon',
                'keputusan.calon:id_calon,id_pengajuan,nama_lengkap,email,no_hp,nomor_induk_pendidikan,institusi_asal,jurusan_prodi',
                'keputusan.calon.pengajuan:id_pengajuan,id_program,kode_pengajuan,jalur,nama_institusi',
                'keputusan.calon.pengajuan.program:id_program,nama_program',
                'evaluasiPeserta:id_evaluasi,id_peserta_magang,status_evaluasi',
            ])
            ->withCount([
                'tugas',
                'tugas as tugas_selesai_count' => fn (Builder $q) => $q->where('status', 'Selesai'),
                'logbook as logbook_disetujui_count' => fn (Builder $q) => $q->where('status', 'Disetujui'),
            ])
            ->when($status !== null, fn (Builder $q) => $q->where('status_magang', $status))
            ->when($jalur !== null, fn (Builder $q) => $q->whereHas(
                'keputusan.calon.pengajuan',
                fn (Builder $pq) => $pq->where('jalur', $jalur)
            ))
            ->when($cari !== '', fn (Builder $q) => $q->where(function (Builder $sub) use ($cari) {
                $sub->whereHas('pengguna', fn (Builder $uq) => $uq
                        ->where('nama_lengkap', 'like', "%{$cari}%")
                        ->orWhere('email', 'like', "%{$cari}%")
                    )
                    ->orWhereHas('keputusan.calon', fn (Builder $cq) => $cq
                        ->where('nama_lengkap', 'like', "%{$cari}%")
                        ->orWhere('nomor_induk_pendidikan', 'like', "%{$cari}%")
                        ->orWhere('institusi_asal', 'like', "%{$cari}%")
                        ->orWhere('jurusan_prodi', 'like', "%{$cari}%")
                        ->orWhereHas('pengajuan', fn (Builder $pq) => $pq
                            ->where('nama_institusi', 'like', "%{$cari}%")
                            ->orWhereHas('program', fn (Builder $prq) => $prq
                                ->where('nama_program', 'like', "%{$cari}%")
                            )
                        )
                    );
            }))
            ->orderByRaw("CASE status_magang WHEN 'Aktif' THEN 0 WHEN 'Belum Mulai' THEN 1 WHEN 'Selesai' THEN 2 ELSE 3 END")
            ->orderBy('tanggal_mulai')
            ->orderByDesc('id_peserta_magang')
            ->paginate(15)
            ->withQueryString();

        return view('mentor.bimbingan.index', [
            'pegawai'          => $pegawai,
            'pesertaBimbingan' => $pesertaBimbingan,
            'ringkasan'        => $ringkasan,
            'cari'             => $cari,
            'statusAktif'      => $status,
            'jalurAktif'       => $jalur,
        ]);
    }
}
