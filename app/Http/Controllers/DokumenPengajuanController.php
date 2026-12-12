<?php

namespace App\Http\Controllers;

use App\Models\DokumenPengajuan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DokumenPengajuanController extends Controller
{
    public function show(DokumenPengajuan $dokumen): StreamedResponse
    {
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($dokumen->path_berkas)) {
                return Storage::disk($disk)->response($dokumen->path_berkas, $dokumen->nama_berkas);
            }
        }

        abort(404, 'Berkas tidak ditemukan.');
    }
}
