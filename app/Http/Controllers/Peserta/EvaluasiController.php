<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EvaluasiController extends Controller
{
    public function index(Request $request): View
    {
        $daftar = $request->user()->pesertaMagang()
            ->with(['seksi', 'mentor.pengguna', 'evaluasiPeserta', 'keputusan.calon.pengajuan'])
            ->latest('id_peserta_magang')
            ->get()
            ->map(fn ($peserta) => [
                'peserta' => $peserta,
                'evaluasi' => $peserta->evaluasiPeserta,
                'jalur' => $peserta->keputusan?->calon?->pengajuan?->jalur,
            ]);

        return view('peserta.evaluasi.index', compact('daftar'));
    }
}
