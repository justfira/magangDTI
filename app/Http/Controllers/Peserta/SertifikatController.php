<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\PenyelesaianMagang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SertifikatController extends Controller
{
    private const DISK = 'local';

    public function index(Request $request): View
    {
        $pesertaMagang = $request->user()->pesertaMagang()
            ->with(['seksi', 'penyelesaianMagang' => fn ($q) => $q->latest('id_penyelesaian')])
            ->latest('id_peserta_magang')
            ->get();

        $daftar = $pesertaMagang->map(fn ($peserta) => [
            'peserta' => $peserta,
            'penyelesaian' => $peserta->penyelesaianMagang->first(),
        ]);

        return view('peserta.sertifikat.index', compact('daftar'));
    }

    public function unduh(Request $request, PenyelesaianMagang $penyelesaian): StreamedResponse
    {
        $this->pastikanMilikSendiri($penyelesaian->pesertaMagang);

        abort_if(blank($penyelesaian->path_sertifikat), 404, 'Sertifikat belum tersedia.');
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($penyelesaian->path_sertifikat), 404, 'File sertifikat tidak ditemukan. Silakan hubungi Superadmin.');

        Log::channel('aktivitas')->info('sertifikat_diunduh', [
            'id_penyelesaian' => $penyelesaian->id_penyelesaian,
            'oleh' => auth()->id(),
        ]);

        $namaUnduhan = 'sertifikat-magang-'.(Str::slug((string) $penyelesaian->nomor_sertifikat) ?: $penyelesaian->id_penyelesaian).'.pdf';

        return $disk->download($penyelesaian->path_sertifikat, $namaUnduhan);
    }
}
